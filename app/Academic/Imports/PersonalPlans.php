<?php

namespace App\Academic\Imports;

use App\Academic\AcademicProgress;
use App\Models\AcademicCareer;
use App\Models\CourseRequirement;
use App\Models\Institution;
use App\Models\PersonalPlanImport;
use App\Models\PlanCourse;
use App\Models\StudyPlan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PersonalPlans
{
    public function __construct(private PdfText $reader, private Proposal $parser, private AcademicProgress $progress) {}

    public function upload(User $user, UploadedFile $file): PersonalPlanImport
    {
        $extracted = $this->reader->extract($file);

        return DB::transaction(function () use ($user, $file, $extracted): PersonalPlanImport {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (PersonalPlanImport::where('user_id', $user->id)->where('status', 'draft')->where('expires_at', '>', now())->count() >= 5) {
                throw ValidationException::withMessages(['pdf' => 'Ya tenés cinco borradores. Cancelá alguno antes de cargar otro PDF.']);
            }

            return PersonalPlanImport::create(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'source_filename' => mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $file->getClientOriginalName()))) ?? 'documento.pdf', 0, 200), 'source_hash' => $extracted['hash'], 'page_count' => $extracted['pages'], 'extracted_text' => $extracted['text'], 'proposal' => $this->parser->fromText($extracted['text']), 'expires_at' => now()->addDays(7)]);
        });
    }

    public function pruneExpired(): int
    {
        return PersonalPlanImport::where('status', 'draft')->where('expires_at', '<=', now())->update(['status' => 'cancelled', 'extracted_text' => '', 'proposal' => json_encode([], JSON_THROW_ON_ERROR), 'updated_at' => now()]);
    }

    public function owned(User $user, string $id): PersonalPlanImport
    {
        return PersonalPlanImport::where('user_id', $user->id)->findOrFail($id);
    }

    /** @param array<string, mixed> $input */
    public function revise(User $user, string $id, array $input, bool $confirm = false, bool $addRows = false): PersonalPlanImport
    {
        return DB::transaction(function () use ($user, $id, $input, $confirm, $addRows): PersonalPlanImport {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $draft = PersonalPlanImport::where('user_id', $user->id)->lockForUpdate()->findOrFail($id);
            if ($confirm && $draft->status === 'confirmed') {
                return $draft;
            }
            abort_unless($draft->status === 'draft' && $draft->expires_at->isFuture(), 410, 'Este borrador venció o fue cancelado. Cargá nuevamente el PDF.');
            $data = $this->validate($input, $confirm);
            if ((int) $data['revision'] !== $draft->revision) {
                throw ValidationException::withMessages(['revision' => 'La revisión cambió en otra pestaña. Recargá antes de continuar.']);
            }
            $proposal = ['name' => trim($data['name'] ?? ''), 'courses' => $this->courses($data['courses']), 'notice' => $draft->proposal['notice']];
            if ($confirm) {
                $this->validatePlan($proposal);
            } elseif ($addRows) {
                $proposal['courses'] = [...$proposal['courses'], ...array_fill(0, min(5, 100 - count($proposal['courses'])), Proposal::blank())];
            }
            $draft->update(['proposal' => $proposal, 'revision' => $draft->revision + 1]);
            if ($confirm) {
                $plan = $this->createPlan($user, $draft, $proposal);
                $this->progress->select($user, $plan->id);
                $draft->update(['status' => 'confirmed', 'study_plan_id' => $plan->id, 'extracted_text' => '']);
            }

            return $draft->fresh();
        });
    }

    public function cancel(User $user, string $id): void
    {
        DB::transaction(function () use ($user, $id): void {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $draft = PersonalPlanImport::where('user_id', $user->id)->lockForUpdate()->findOrFail($id);
            if ($draft->status === 'draft') {
                $draft->update(['status' => 'cancelled', 'proposal' => [], 'extracted_text' => '']);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validate(array $input, bool $confirm): array
    {
        return Validator::make($input, [
            'revision' => ['required', 'integer', 'min:1'],
            'name' => [$confirm ? 'required' : 'nullable', 'string', 'max:200'],
            'courses' => ['required', 'array', 'min:1', 'max:100'],
            'courses.*' => ['required', 'array:code,name,year,hours,requirements_known,coursework,finals,exam'],
            'courses.*.code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
            'courses.*.name' => ['nullable', 'string', 'max:200'],
            'courses.*.year' => ['nullable', 'integer', 'between:1,10'],
            'courses.*.hours' => ['nullable', 'integer', 'between:1,9999'],
            'courses.*.requirements_known' => ['sometimes', 'boolean'],
            'courses.*.coursework' => ['nullable', 'string', 'max:2000'],
            'courses.*.finals' => ['nullable', 'string', 'max:2000'],
            'courses.*.exam' => ['nullable', 'string', 'max:2000'],
            'personal_confirmation' => [$confirm ? 'accepted' : 'sometimes'],
            'user_id' => ['prohibited'], 'study_plan_id' => ['prohibited'], 'owner_user_id' => ['prohibited'],
        ], ['personal_confirmation.accepted' => 'Confirmá que revisaste los datos y que el plan es personal, sin validación institucional.'])->validate();
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function courses(array $rows): array
    {
        return array_values(array_map(function (array $row): array {
            $values = [...Proposal::blank(), ...$row];
            foreach (['code', 'name', 'coursework', 'finals', 'exam'] as $field) {
                $values[$field] = trim($values[$field] ?? '');
            }
            $values['year'] = ($values['year'] ?? '') === '' ? null : (isset($values['year']) ? (int) $values['year'] : null);
            $values['hours'] = ($values['hours'] ?? '') === '' ? null : (isset($values['hours']) ? (int) $values['hours'] : null);
            $values['requirements_known'] = (bool) $values['requirements_known'];

            return $values;
        }, $rows));
    }

    /** @param array<string, mixed> $proposal */
    private function validatePlan(array &$proposal): void
    {
        // Entirely empty editor rows are placeholders, never persisted as invented subjects.
        $proposal['courses'] = array_values(array_filter($proposal['courses'], fn (array $row): bool => $row['code'] !== '' || $row['name'] !== '' || $row['year'] !== null || $row['hours'] !== null || $row['coursework'] !== '' || $row['finals'] !== '' || $row['exam'] !== ''));
        Validator::make($proposal, ['courses' => ['required', 'array', 'min:1', 'max:100'], 'courses.*.code' => ['required', 'distinct:strict'], 'courses.*.name' => ['required'], 'courses.*.year' => ['required']])->validate();
        $codes = array_column($proposal['courses'], 'code');
        $graph = [];
        foreach ($proposal['courses'] as $index => $row) {
            $graph[$row['code']] = [];
            foreach (['coursework', 'finals', 'exam'] as $kind) {
                $refs = $this->references($row[$kind]);
                if ($refs !== [] && ! $row['requirements_known']) {
                    throw ValidationException::withMessages(['courses.'.$index.'.requirements_known' => 'Revisá y confirmá las correlativas de esta materia, o quitá los códigos si no las conocés.']);
                }
                if (count($refs) !== count(array_unique($refs)) || in_array($row['code'], $refs, true) || array_diff($refs, $codes) !== []) {
                    throw ValidationException::withMessages(['courses.'.$index.'.'.$kind => 'Las correlativas deben ser códigos únicos de otras materias de este borrador.']);
                }
                $graph[$row['code']] = [...$graph[$row['code']], ...$refs];
            }
        }
        $done = [];
        $visiting = [];
        foreach ($codes as $code) {
            $this->visit($code, $graph, $done, $visiting);
        }
    }

    /**
     * @param  array<string, list<string>>  $graph
     * @param  array<string, bool>  $done
     * @param  array<string, bool>  $visiting
     */
    private function visit(string $code, array $graph, array &$done, array &$visiting): void
    {
        if ($visiting[$code] ?? false) {
            throw ValidationException::withMessages(['courses' => 'Las correlativas forman un ciclo. Revisá las referencias antes de confirmar.']);
        }
        if ($done[$code] ?? false) {
            return;
        }
        $visiting[$code] = true;
        foreach ($graph[$code] as $next) {
            $this->visit($next, $graph, $done, $visiting);
        }
        $visiting[$code] = false;
        $done[$code] = true;
    }

    /** @return list<string> */
    private function references(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn (string $code): bool => $code !== ''));
    }

    /** @param array<string, mixed> $proposal */
    private function createPlan(User $user, PersonalPlanImport $draft, array $proposal): StudyPlan
    {
        $institution = Institution::firstOrCreate(['key' => 'personal-plans'], ['name' => 'Planes personales sin validación institucional', 'metadata' => ['personal' => true]]);
        $career = AcademicCareer::create(['institution_id' => $institution->id, 'key' => 'personal-'.$draft->id, 'name' => $proposal['name']]);
        $plan = StudyPlan::create(['academic_career_id' => $career->id, 'owner_user_id' => $user->id, 'key' => 'personal-'.$draft->id, 'entry_cohort_from' => null, 'entry_cohort_to' => null, 'resolution' => null, 'content_hash' => hash('sha256', json_encode($proposal, JSON_THROW_ON_ERROR)), 'source_data' => ['personal' => true, 'source' => ['filename' => $draft->source_filename, 'sha256' => $draft->source_hash, 'page_count' => $draft->page_count], 'confirmed_at' => now()->toIso8601String(), 'requirements_status' => 'user_reviewed_per_course']]);
        $ids = [];
        foreach ($proposal['courses'] as $index => $row) {
            $course = PlanCourse::create(['study_plan_id' => $plan->id, 'key' => $plan->key.':'.$row['code'], 'code' => $row['code'], 'academic_year' => $row['year'], 'catalog_order' => $index + 1, 'source_name' => $row['name'], 'display_name' => $row['name'], 'hours' => $row['hours'], 'field_type' => null, 'accreditation_instance' => null, 'free_exam_allowed' => null, 'source_data' => ['personal' => true, 'requirements_known' => $row['requirements_known'], 'reviewed_by_owner' => true]]);
            $ids[$row['code']] = $course->id;
        }
        foreach ($proposal['courses'] as $row) {
            foreach (['coursework' => 'to_enroll_requires_coursework', 'finals' => 'to_enroll_requires_finals', 'exam' => 'to_take_final_requires_finals'] as $field => $kind) {
                foreach ($this->references($row[$field]) as $code) {
                    CourseRequirement::create(['study_plan_id' => $plan->id, 'plan_course_id' => $ids[$row['code']], 'required_course_id' => $ids[$code], 'kind' => $kind]);
                }
            }
        }

        return $plan;
    }
}
