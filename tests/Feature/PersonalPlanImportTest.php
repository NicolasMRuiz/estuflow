<?php

namespace Tests\Feature;

use App\Academic\AcademicProgress;
use App\Academic\Advisory;
use App\Academic\CatalogImporter;
use App\Academic\Imports\PdfText;
use App\Academic\Imports\PersonalPlans;
use App\Academic\Imports\Proposal;
use App\Models\AcademicEnrollment;
use App\Models\PersonalPlanImport;
use App\Models\StudyPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PersonalPlanImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        app(CatalogImporter::class)->file();
    }

    private function file(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('plan-prueba.pdf', file_get_contents(base_path('tests/Fixtures/personal-plan.pdf')));
    }

    private function draft(User $user, string $text = "Carrera: Mi carrera privada\nA1;1;Matemática;64 h\nA2;4;Programación"): PersonalPlanImport
    {
        $this->mock(PdfText::class)->shouldReceive('extract')->once()->andReturn(['text' => $text, 'pages' => 1, 'hash' => str_repeat('a', 64)]);

        return app(PersonalPlans::class)->upload($user, $this->file());
    }

    /** @return array<string, mixed> */
    private function input(PersonalPlanImport $draft): array
    {
        return ['revision' => $draft->revision, 'name' => $draft->proposal['name'], 'courses' => $draft->proposal['courses'], 'personal_confirmation' => '1'];
    }

    public function test_upload_requires_authenticated_verified_account_and_real_pdf_type(): void
    {
        $this->get(route('academic.import.create'))->assertRedirect('/login');
        $this->actingAs(User::factory()->unverified()->create())->get(route('academic.import.create'))->assertRedirect('/verificar-email');
        $this->actingAs(User::factory()->create())->post(route('academic.import.store'), ['pdf' => UploadedFile::fake()->createWithContent('invento.pdf', 'This is not a PDF')])->assertSessionHasErrors('pdf');
        $this->assertDatabaseCount('personal_plan_imports', 0);
    }

    public function test_real_pdf_parser_reads_fixture_and_keeps_unknown_values_unknown(): void
    {
        $result = app(PdfText::class)->extract($this->file());
        $this->assertSame(1, $result['pages']);
        $this->assertSame(hash_file('sha256', base_path('tests/Fixtures/personal-plan.pdf')), $result['hash']);
        $proposal = app(Proposal::class)->fromText($result['text']);
        $this->assertCount(2, $proposal['courses']);
        $this->assertSame(64, $proposal['courses'][0]['hours']);
        $this->assertFalse($proposal['courses'][0]['requirements_known']);
        $this->assertSame('A2', $proposal['courses'][1]['code']);
    }

    public function test_explicit_headers_can_propose_requirements_but_never_mark_them_reviewed(): void
    {
        $proposal = app(Proposal::class)->fromText("Carrera: Datos ficticios\nCódigo;Año;Materia;Horas totales;Cursadas aprobadas para cursar;Finales aprobados para cursar;Finales aprobados para rendir\nA1;1;Álgebra;64;;;\nA2;2;Cálculo;96;A1;;A1");
        $this->assertCount(2, $proposal['courses']);
        $this->assertSame('A1', $proposal['courses'][1]['coursework']);
        $this->assertSame('', $proposal['courses'][1]['finals']);
        $this->assertSame('A1', $proposal['courses'][1]['exam']);
        $this->assertSame(96, $proposal['courses'][1]['hours']);
        $this->assertFalse($proposal['courses'][1]['requirements_known']);
    }

    public function test_scan_or_unrelated_text_only_produces_empty_review_never_a_plan(): void
    {
        $user = User::factory()->create();
        $draft = $this->draft($user, 'Un recibo de compra sin materias ni filas académicas.');
        $this->assertStringContainsString('otro tema', $draft->proposal['notice']);
        $this->assertSame('', $draft->proposal['courses'][0]['name']);
        $this->assertDatabaseCount('study_plans', 3);
        $scan = app(Proposal::class)->fromText('');
        $this->assertStringContainsString('no hicimos OCR', $scan['notice']);
        $this->assertNull($scan['courses'][0]['hours']);
        $this->actingAs($user)->post(route('academic.import.save', $draft->id), [...$this->input($draft), 'action' => 'confirm', 'name' => 'Plan vacío'])->assertSessionHasErrors('courses');
        $this->assertDatabaseCount('study_plans', 3);
    }

    public function test_read_timeout_or_output_failure_is_validation_error_without_persistence(): void
    {
        $user = User::factory()->create();
        $this->mock(PdfText::class)->shouldReceive('extract')->once()->andThrow(ValidationException::withMessages(['pdf' => 'El PDF excede el tiempo o el tamaño de lectura permitido.']));
        $this->actingAs($user)->post(route('academic.import.store'), ['pdf' => $this->file()])->assertSessionHasErrors('pdf');
        $this->assertDatabaseCount('personal_plan_imports', 0);
        $this->assertDatabaseCount('study_plans', 3);
    }

    public function test_parser_rejects_encrypted_oversized_and_invalid_documents(): void
    {
        foreach (["Pages: 31\nEncrypted: no\n", "Pages: 1\nEncrypted: yes (print:yes copy:no)\n", 'Not a page report'] as $metadata) {
            $reader = new class($metadata) extends PdfText
            {
                public function __construct(private string $metadata) {}

                protected function run(array $arguments, int $seconds, int $budget): string
                {
                    return $this->metadata;
                }
            };
            try {
                $reader->extract($this->file());
                $this->fail('The parser must reject invalid/encrypted/excessive metadata.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('pdf', $exception->errors());
            }
        }
        $tooLarge = UploadedFile::fake()->createWithContent('large.pdf', '%PDF-'.str_repeat('x', PdfText::MAX_BYTES));
        try {
            app(PdfText::class)->extract($tooLarge);
            $this->fail('The parser must reject oversized files before executing a process.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('pdf', $exception->errors());
        }
    }

    public function test_corrupt_pdf_is_rejected_before_review(): void
    {
        $this->actingAs(User::factory()->create())->post(route('academic.import.store'), ['pdf' => UploadedFile::fake()->createWithContent('roto.pdf', "%PDF-1.4\ncorrupt data")])->assertSessionHasErrors('pdf');
        $this->assertDatabaseCount('personal_plan_imports', 0);
    }

    public function test_review_save_confirm_and_finish_preserve_existing_progress_until_explicit_activation(): void
    {
        $user = User::factory()->create();
        $original = $this->configureAcademic($user);
        $course = $original->plan->courses->first();
        app(AcademicProgress::class)->save($user, [$course->id => ['status' => 'approved', 'approval_method' => 'final']]);
        $completed = $original->completed_at;
        $draft = $this->draft($user);
        $this->actingAs($user)->get(route('academic.import.review', $draft->id))->assertOk()->assertSee('Revisá tu plan');
        $input = $this->input($draft);
        $input['name'] = 'Carrera corregida por mí';
        $this->post(route('academic.import.save', $draft->id), [...$input, 'action' => 'save'])->assertSessionHas('status');
        $draft->refresh();
        $this->assertDatabaseCount('study_plans', 3);
        $this->post(route('academic.import.save', $draft->id), [...$this->input($draft), 'action' => 'confirm'])->assertRedirect(route('academic.draft'));
        $draft->refresh();
        $this->assertSame('confirmed', $draft->status);
        $this->assertSame('', $draft->extracted_text);
        $this->assertSame($original->id, app(AcademicProgress::class)->active($user)->id);
        $this->assertEquals($completed, $original->fresh()->completed_at);
        $this->assertSame('approved', $original->progress()->where('plan_course_id', $course->id)->sole()->status);
        $candidate = app(AcademicProgress::class)->candidate($user);
        $this->assertSame($user->id, $candidate->plan->owner_user_id);
        $this->assertSame(4, $candidate->plan->courses->max('academic_year'));
        $this->assertNull($candidate->plan->courses->last()->hours);
        $this->assertNull($candidate->plan->entry_cohort_from);
        $this->assertSame(0, $candidate->plan->yearRules->count());
        $this->post(route('academic.import.save', $draft->id), [...$input, 'action' => 'confirm'])->assertRedirect(route('academic.draft'));
        $this->assertDatabaseCount('study_plans', 4);
        $this->get(route('academic.summary'))->assertOk();
        $this->post(route('academic.finish'), ['candidate_id' => $candidate->id])->assertRedirect('/dashboard');
        $this->assertSame($candidate->id, app(AcademicProgress::class)->active($user)->id);
        $this->get(route('career.detail', $candidate->plan->courses->last()->id))->assertOk()->assertSee('Sin información sobre correlativas')->assertDontSee('Se requieren al menos dos');
        $this->assertSame('uncertain', (new Advisory(app(AcademicProgress::class)->active($user)))->year(4)['state']);
    }

    public function test_foreign_drafts_and_private_plans_cannot_be_read_selected_or_edited(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $draft = $this->draft($owner);
        app(PersonalPlans::class)->revise($owner, $draft->id, $this->input($draft), true);
        $plan = StudyPlan::where('owner_user_id', $owner->id)->sole();
        $this->actingAs($other)->get(route('academic.choose'))->assertOk()->assertDontSee('Mi carrera privada');
        $this->get(route('academic.import.review', $draft->id))->assertNotFound();
        $this->post(route('academic.import.save', $draft->id), $this->input($draft))->assertNotFound();
        $this->post(route('academic.import.cancel', $draft->id))->assertNotFound();
        $this->post(route('academic.select'), ['plan_id' => $plan->id])->assertNotFound();
        $this->assertNull(app(AcademicProgress::class)->candidate($other));
        $this->assertSame(3, app(CatalogImporter::class)->file());
    }

    public function test_confirmation_requires_review_ack_and_rejects_duplicate_code_unknown_refs_and_cycles_atomically(): void
    {
        $user = User::factory()->create();
        $draft = $this->draft($user);
        $input = [...$this->input($draft), 'action' => 'confirm'];
        $input['personal_confirmation'] = '0';
        $this->actingAs($user)->post(route('academic.import.save', $draft->id), $input)->assertSessionHasErrors('personal_confirmation');
        $input['personal_confirmation'] = '1';
        $input['courses'][1]['code'] = 'A1';
        $this->post(route('academic.import.save', $draft->id), $input)->assertSessionHasErrors('courses.0.code');
        $input = [...$this->input($draft), 'action' => 'confirm'];
        $input['courses'][0]['requirements_known'] = true;
        $input['courses'][0]['coursework'] = 'NOT-IN-PLAN';
        $this->post(route('academic.import.save', $draft->id), $input)->assertSessionHasErrors('courses.0.coursework');
        $input['courses'][0]['coursework'] = 'A2';
        $input['courses'][1]['requirements_known'] = true;
        $input['courses'][1]['finals'] = 'A1';
        $this->post(route('academic.import.save', $draft->id), $input)->assertSessionHasErrors('courses');
        $this->assertDatabaseCount('study_plans', 3);
        $this->assertSame(1, $draft->fresh()->revision);
    }

    public function test_cancellation_expiration_stale_revision_and_forged_owner_preserve_configuration(): void
    {
        $user = User::factory()->create();
        $original = $this->configureAcademic($user);
        $draft = $this->draft($user);
        $this->actingAs($user)->post(route('academic.import.save', $draft->id), [...$this->input($draft), 'user_id' => 999])->assertSessionHasErrors('user_id');
        $this->post(route('academic.import.save', $draft->id), [...$this->input($draft), 'revision' => 99])->assertSessionHasErrors('revision');
        $this->post(route('academic.import.cancel', $draft->id))->assertRedirect(route('academic.choose'));
        $this->get(route('academic.import.review', $draft->id))->assertGone();
        $this->assertSame([], $draft->fresh()->proposal);
        $this->assertSame('', $draft->fresh()->extracted_text);
        $this->assertSame($original->id, app(AcademicProgress::class)->active($user)->id);
        $expired = PersonalPlanImport::create(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'source_filename' => 'viejo.pdf', 'source_hash' => str_repeat('b', 64), 'page_count' => 1, 'extracted_text' => '', 'proposal' => [], 'expires_at' => now()->subSecond()]);
        $this->get(route('academic.import.review', $expired->id))->assertGone();
        $this->assertSame(1, app(PersonalPlans::class)->pruneExpired());
        $this->assertSame('cancelled', $expired->fresh()->status);
        $this->assertSame([], $expired->fresh()->proposal);
        $this->assertDatabaseCount('academic_enrollments', 1);
    }

    public function test_personal_plan_keeps_explicit_requirements_separate_and_unknown_hours_nullable(): void
    {
        $user = User::factory()->create();
        $draft = $this->draft($user);
        $input = $this->input($draft);
        $input['courses'][1]['requirements_known'] = true;
        $input['courses'][1]['coursework'] = 'A1';
        app(PersonalPlans::class)->revise($user, $draft->id, $input, true);
        $candidate = app(AcademicProgress::class)->candidate($user);
        $course = $candidate->plan->courses->last();
        $this->assertNull($course->hours);
        $this->assertNull($course->accreditation_instance);
        $this->assertSame('to_enroll_requires_coursework', $course->requirements->sole()->kind);
        $this->assertSame('A1', $course->requirements->sole()->requiredCourse->code);
        $this->assertSame(1, AcademicEnrollment::where('user_id', $user->id)->count());
    }
}
