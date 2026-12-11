<?php

namespace App\Planning;

use App\Academic\AcademicProgress;
use App\Models\AcademicEnrollment;
use App\Models\PlannerAlternative;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class Planner
{
    public function __construct(private AcademicProgress $progress) {}

    public function own(User $user, int $id): PlannerAlternative
    {
        return PlannerAlternative::where('user_id', $user->id)->with(['studyPlan.career', 'courses', 'enrollment'])->findOrFail($id);
    }

    public function writable(User $user, PlannerAlternative $alternative): bool
    {
        return $alternative->user_id === $user->id && AcademicEnrollment::whereKey($alternative->academic_enrollment_id)->where('user_id', $user->id)->where('is_active', true)->whereNotNull('completed_at')->where('is_candidate', false)->exists();
    }

    public function active(User $user): AcademicEnrollment
    {
        abort_unless($user->hasVerifiedEmail(), 403);
        $enrollment = $this->progress->active($user);
        if (! $enrollment?->completed_at || $enrollment->is_candidate) {
            throw ValidationException::withMessages(['planner' => 'Confirmá primero tu carrera en la configuración académica para planificar.']);
        }

        return $enrollment;
    }

    /** @param array<string, mixed> $input */
    public function save(User $user, array $input, ?int $id = null): PlannerAlternative
    {
        $data = Validator::make($input, PlannerInput::rules($id !== null), PlannerInput::messages())->validate();

        return DB::transaction(function () use ($user, $data, $id): PlannerAlternative {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $alternative = $id ? PlannerAlternative::where('user_id', $user->id)->lockForUpdate()->findOrFail($id) : new PlannerAlternative;
            $enrollment = $this->active($user);
            if ((int) $data['enrollment_id'] !== $enrollment->id || ($id && ! $this->writable($user, $alternative))) {
                throw ValidationException::withMessages(['planner' => 'La carrera activa cambió. Volvé al Planificador y revisá esta alternativa. Las anteriores se conservan en modo lectura.']);
            }
            if ($id && (int) $data['revision'] !== $alternative->revision) {
                throw ValidationException::withMessages(['planner' => 'Esta alternativa cambió en otra pestaña. Volvé a abrirla antes de guardar.']);
            }
            if (! $id && (PlannerAlternative::where('academic_enrollment_id', $enrollment->id)->count() >= 20 || PlannerAlternative::where('user_id', $user->id)->count() >= 100)) {
                throw ValidationException::withMessages(['planner' => 'Alcanzaste el límite de alternativas (20 por carrera y 100 por cuenta). Eliminá una que ya no necesites.']);
            }
            $ids = array_map('intval', $data['course_ids']);
            if (array_diff($ids, $enrollment->plan->courses->modelKeys()) !== []) {
                throw ValidationException::withMessages(['course_ids' => 'Elegí materias de tu carrera activa.']);
            }
            $alternative->fill(['user_id' => $user->id, 'academic_enrollment_id' => $enrollment->id, 'study_plan_id' => $enrollment->study_plan_id, 'name' => $data['name'], 'period' => $data['period'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'weekly_hours' => $data['weekly_hours'] ?? null, 'note' => $data['note'] ?? null, 'revision' => $id ? $alternative->revision + 1 : 1]);
            $alternative->save();
            $alternative->courses()->sync(array_fill_keys($ids, ['study_plan_id' => $enrollment->study_plan_id]));

            return $alternative;
        });
    }

    public function delete(User $user, int $id, int $revision): void
    {
        DB::transaction(function () use ($user, $id, $revision): void {
            abort_unless($user->hasVerifiedEmail(), 403);
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $alternative = PlannerAlternative::where('user_id', $user->id)->lockForUpdate()->findOrFail($id);
            if (! $this->writable($user, $alternative) || $revision !== $alternative->revision) {
                throw ValidationException::withMessages(['planner' => 'La alternativa cambió o pertenece a una carrera inactiva. Volvé a revisarla.']);
            }
            $alternative->delete();
        });
    }
}
