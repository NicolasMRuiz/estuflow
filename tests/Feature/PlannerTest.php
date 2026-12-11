<?php

namespace Tests\Feature;

use App\Academic\AcademicProgress;
use App\Models\CalendarEvent;
use App\Models\CourseProgress;
use App\Models\EventReminder;
use App\Models\PlannerAlternative;
use App\Models\PlannerCalendarLink;
use App\Models\StudyPlan;
use App\Models\User;
use App\Planning\Planner;
use App\Planning\PlannerOverview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Notification::fake();
        $this->travelTo(now()->setDate(2026, 12, 11)->setTime(12, 0));
    }

    /** @return array<string, mixed> */
    private function input(User $user, array $replace = []): array
    {
        $enrollment = app(AcademicProgress::class)->active($user);

        return array_replace(['enrollment_id' => $enrollment->id, 'name' => 'Un paso posible', 'period' => 'Primer cuatrimestre 2027', 'starts_on' => '2027-03-01', 'ends_on' => '2027-07-31', 'weekly_hours' => 12, 'note' => 'Mi alternativa personal', 'course_ids' => $enrollment->plan->courses->take(2)->modelKeys()], $replace);
    }

    private function alternative(User $user): PlannerAlternative
    {
        return app(Planner::class)->save($user, $this->input($user));
    }

    /** @return array<string, mixed> */
    private function commitment(PlannerAlternative $alternative, array $replace = []): array
    {
        return array_replace(['submission_key' => (string) Str::uuid(), 'revision' => $alternative->revision, 'confirm' => '1', 'plan_course_id' => $alternative->courses->first()->id, 'title' => 'Repasar la unidad 2', 'type' => 'other', 'start_date' => '2027-03-10', 'start_time' => '19:00', 'reminder_options' => ['at_start'], 'email_reminders' => '0'], $replace);
    }

    public function test_guest_unverified_and_unconfigured_accounts_cannot_create_a_plan(): void
    {
        $this->get('/planificador')->assertRedirect('/login');
        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->get('/planificador')->assertRedirect('/verificar-email');
        $verified = User::factory()->create();
        $this->actingAs($verified)->get('/planificador')->assertOk()->assertSee('Confirmá tu configuración académica');
        $this->get('/planificador/nuevo')->assertRedirectToRoute('academic.choose');
        $this->post('/planificador', ['enrollment_id' => 99, 'name' => 'Plan', 'period' => 'Prueba', 'starts_on' => '2027-01-01', 'ends_on' => '2027-02-01', 'course_ids' => [1]])->assertSessionHasErrors('planner');
        $this->assertDatabaseCount('planner_alternatives', 0);
    }

    public function test_save_edit_cancel_and_reload_preserve_personal_progress(): void
    {
        $user = User::factory()->create();
        $enrollment = $this->configureAcademic($user);
        $before = $enrollment->progress->map->getAttributes()->all();
        $this->actingAs($user)->get('/planificador/nuevo')->assertOk()->assertSee('no modifica tu avance');
        $this->post('/planificador', $this->input($user))->assertRedirect();
        $alternative = PlannerAlternative::sole();
        $this->assertSame(2, $alternative->courses()->count());
        $this->get('/planificador/'.$alternative->id)->assertOk()->assertSee('Un paso posible')->assertSee('Mi alternativa personal')->assertSee('horas informadas en el plan');
        $this->get('/planificador/'.$alternative->id.'/editar?year=2')->assertOk()->assertSee('Cancelar');
        $this->get('/planificador/'.$alternative->id)->assertOk();
        $this->assertSame('Un paso posible', $alternative->fresh()->name);
        $this->post('/planificador/'.$alternative->id, $this->input($user, ['revision' => 1, 'name' => 'Otra posibilidad']))->assertRedirectToRoute('planner.show', $alternative->id);
        $this->assertSame('Otra posibilidad', $alternative->fresh()->name);
        $this->assertSame(2, $alternative->fresh()->revision);
        $this->assertSame($before, CourseProgress::where('academic_enrollment_id', $enrollment->id)->get()->map->getAttributes()->all());
        $this->assertDatabaseCount('calendar_events', 0);
        Notification::assertNothingSent();
    }

    public function test_validation_rejects_foreign_courses_payloads_limits_and_stale_revisions_atomically(): void
    {
        $user = User::factory()->create();
        $enrollment = $this->configureAcademic($user);
        $foreign = StudyPlan::whereKeyNot($enrollment->study_plan_id)->first()->courses->first();
        $this->actingAs($user);
        foreach ([['name' => []], ['name' => str_repeat('x', 101)], ['course_ids' => []], ['course_ids' => [$foreign->id]], ['course_ids' => [1, 1]], ['course_ids' => range(1, 101)], ['weekly_hours' => 169], ['starts_on' => '2027-02-30'], ['ends_on' => '2027-02-01'], ['user_id' => 20], ['study_plan_id' => $enrollment->study_plan_id], ['note' => str_repeat('x', 2001)]] as $invalid) {
            $this->post('/planificador', $this->input($user, $invalid))->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('planner_alternatives', 0);
        $alternative = $this->alternative($user);
        $this->post('/planificador/'.$alternative->id, $this->input($user, ['revision' => 99, 'name' => 'No guardar']))->assertSessionHasErrors('planner');
        $this->assertSame('Un paso posible', $alternative->fresh()->name);
        $this->assertSame(1, $alternative->fresh()->revision);
    }

    public function test_other_users_cannot_read_edit_delete_or_schedule_an_alternative(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->configureAcademic($owner);
        $this->configureAcademic($other);
        $alternative = $this->alternative($owner);
        $this->actingAs($other);
        foreach (['', '/editar', '/eliminar', '/calendario'] as $suffix) {
            $this->get('/planificador/'.$alternative->id.$suffix)->assertNotFound();
        }
        $this->post('/planificador/'.$alternative->id, $this->input($other, ['revision' => 1]))->assertNotFound();
        $this->post('/planificador/'.$alternative->id.'/eliminar', ['confirm' => 1, 'revision' => 1])->assertNotFound();
        $this->post('/planificador/'.$alternative->id.'/calendario', $this->commitment($alternative))->assertNotFound();
        $this->assertDatabaseCount('planner_alternatives', 1);
        $this->assertDatabaseCount('calendar_events', 0);
    }

    public function test_career_change_keeps_previous_alternatives_read_only_and_rejects_old_forms(): void
    {
        $user = User::factory()->create();
        $old = $this->configureAcademic($user);
        $alternative = $this->alternative($user);
        $oldInput = $this->input($user);
        $progress = app(AcademicProgress::class);
        $candidate = $progress->select($user, StudyPlan::whereKeyNot($old->study_plan_id)->first()->id);
        // An unconfirmed candidate does not displace the confirmed career.
        $this->assertTrue(app(Planner::class)->writable($user, $alternative));
        $this->actingAs($user)->post('/planificador', array_replace($oldInput, ['enrollment_id' => $candidate->id]))->assertSessionHasErrors('planner');
        $progress->finish($user);
        $this->get('/planificador/'.$alternative->id)->assertOk()->assertSee('Sólo lectura');
        $this->get('/planificador/'.$alternative->id.'/editar')->assertRedirectToRoute('planner.show', $alternative->id);
        $this->post('/planificador/'.$alternative->id, array_replace($oldInput, ['revision' => 1]))->assertSessionHasErrors('planner');
        $this->post('/planificador/'.$alternative->id.'/eliminar', ['confirm' => 1, 'revision' => 1])->assertSessionHasErrors('planner');
        $this->post('/planificador/'.$alternative->id.'/calendario', $this->commitment($alternative))->assertSessionHasErrors('planner');
        $this->assertDatabaseCount('calendar_events', 0);
        $progress->select($user, $old->study_plan_id);
        $progress->finish($user);
        $this->assertTrue(app(Planner::class)->writable($user, $alternative));
        $this->get('/planificador/'.$alternative->id.'/editar')->assertOk();
    }

    public function test_hours_are_from_source_orientation_does_not_block_and_missing_hours_are_explicit(): void
    {
        $user = User::factory()->create();
        $enrollment = $this->configureAcademic($user);
        $enrollment = app(AcademicProgress::class)->active($user);
        $course = $enrollment->plan->courses->firstWhere('academic_year', 2);
        $alternative = app(Planner::class)->save($user, $this->input($user, ['course_ids' => [$course->id], 'weekly_hours' => 7]));
        $overview = app(PlannerOverview::class)->forAlternative($alternative->load('courses'), $enrollment);
        $this->assertSame($course->hours, $overview['hours']);
        $this->assertSame((int) ceil($course->hours / 7), $overview['weeks']);
        $this->assertSame('missing', $overview['guidance'][$course->id]['enrollment']);
        $this->actingAs($user)->get('/planificador/'.$alternative->id)->assertOk()->assertSee('Faltan condiciones declaradas')->assertSee('no autoriza la inscripción');
        $course->hours = null; // Unknown source information; no invented zero or weekly schedule.
        $unknown = app(PlannerOverview::class)->forCourses($enrollment, collect([$course]), 7);
        $this->assertSame(0, $unknown['hours']);
        $this->assertSame(1, $unknown['unknown_hours']);
        $this->assertNull($unknown['weeks']);
    }

    public function test_confirmation_and_revision_are_required_for_delete_and_calendar_events_are_preserved(): void
    {
        $user = User::factory()->create();
        $this->configureAcademic($user);
        $alternative = $this->alternative($user);
        $this->actingAs($user);
        $this->post('/planificador/'.$alternative->id.'/calendario', $this->commitment($alternative))->assertRedirect();
        $this->get('/planificador/'.$alternative->id.'/eliminar')->assertOk()->assertSee('Cancelar');
        $this->assertDatabaseCount('planner_alternatives', 1);
        $this->post('/planificador/'.$alternative->id.'/eliminar', ['revision' => 1])->assertSessionHasErrors('confirm');
        $this->post('/planificador/'.$alternative->id.'/eliminar', ['confirm' => 1, 'revision' => 99])->assertSessionHasErrors('planner');
        $this->post('/planificador/'.$alternative->id.'/eliminar', ['confirm' => 1, 'revision' => 1])->assertRedirectToRoute('planner.index');
        $this->assertDatabaseCount('planner_alternatives', 0);
        $this->assertDatabaseCount('planner_courses', 0);
        $this->assertDatabaseCount('planner_calendar_links', 0);
        $this->assertDatabaseCount('calendar_events', 1);
        $this->assertDatabaseCount('event_reminders', 1);
    }

    public function test_explicit_commitment_uses_events_and_double_post_is_persistently_idempotent(): void
    {
        $user = User::factory()->create();
        $enrollment = $this->configureAcademic($user);
        $alternative = $this->alternative($user);
        $before = $enrollment->progress->map->getAttributes()->all();
        $input = $this->commitment($alternative);
        $this->actingAs($user)->get('/planificador/'.$alternative->id.'/calendario')->assertOk()->assertSee('Crear en mi calendario');
        $this->assertDatabaseCount('calendar_events', 0);
        $this->post('/planificador/'.$alternative->id.'/calendario', $input)->assertRedirect();
        $event = CalendarEvent::sole();
        $this->assertSame('2027-03-10 22:00', $event->starts_at->format('Y-m-d H:i'));
        $this->assertSame($input['plan_course_id'], $event->plan_course_id);
        $this->assertSame('other', $event->type);
        $this->assertFalse($event->email_reminders);
        $this->assertSame('off', EventReminder::sole()->email_status);
        $this->post('/planificador/'.$alternative->id.'/calendario', $input)->assertRedirectToRoute('calendar.show', $event->id);
        $this->assertDatabaseCount('calendar_events', 1);
        $this->assertDatabaseCount('planner_calendar_links', 1);
        $this->assertDatabaseCount('event_reminders', 1);
        $this->assertSame($before, CourseProgress::where('academic_enrollment_id', $enrollment->id)->get()->map->getAttributes()->all());
        Notification::assertNothingSent();
    }

    public function test_calendar_rejects_unconfirmed_stale_unselected_out_of_period_and_invalid_input_atomically(): void
    {
        $user = User::factory()->create();
        $enrollment = $this->configureAcademic($user);
        $alternative = $this->alternative($user);
        $notSelected = $enrollment->plan->courses->last()->id;
        $this->actingAs($user);
        foreach ([['confirm' => 0], ['revision' => 99], ['plan_course_id' => $notSelected], ['start_date' => '2027-02-28'], ['end_date' => '2027-08-01', 'end_time' => '22:00'], ['start_time' => ''], ['end_time' => '18:00'], ['submission_key' => 'no-uuid'], ['type' => 'class'], ['email_reminders' => 1, 'reminder_options' => []], ['user_id' => 99], ['all_day' => 1], ['reminder_options' => ['same_morning']]] as $invalid) {
            $this->post('/planificador/'.$alternative->id.'/calendario', $this->commitment($alternative, $invalid))->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('calendar_events', 0);
        $this->assertDatabaseCount('planner_calendar_links', 0);
        $this->assertDatabaseCount('event_reminders', 0);
    }

    public function test_reused_submission_with_new_payload_or_deleted_event_never_creates_another_event(): void
    {
        $user = User::factory()->create();
        $this->configureAcademic($user);
        $alternative = $this->alternative($user);
        $input = $this->commitment($alternative);
        $this->actingAs($user)->post('/planificador/'.$alternative->id.'/calendario', $input)->assertRedirect();
        $this->post('/planificador/'.$alternative->id.'/calendario', array_replace($input, ['title' => 'Otro título']))->assertSessionHasErrors('planner');
        CalendarEvent::sole()->delete();
        $this->post('/planificador/'.$alternative->id.'/calendario', $input)->assertSessionHasErrors('planner');
        $this->assertSame(1, CalendarEvent::withTrashed()->count());
        $this->assertDatabaseCount('planner_calendar_links', 1);
    }

    public function test_commitment_without_reminders_does_not_invent_notices_and_text_is_escaped(): void
    {
        $user = User::factory()->create();
        $this->configureAcademic($user);
        $alternative = app(Planner::class)->save($user, $this->input($user, ['name' => '<script>bad()</script>', 'note' => '<img src=x onerror=bad()>']));
        $this->actingAs($user)->get('/planificador/'.$alternative->id)->assertOk()->assertSee('&lt;script&gt;bad()&lt;/script&gt;', false)->assertDontSee('<script>bad()</script>', false);
        $this->post('/planificador/'.$alternative->id.'/calendario', $this->commitment($alternative, ['type' => 'exam', 'reminder_options' => []]))->assertRedirect();
        $this->assertSame('exam', CalendarEvent::sole()->type);
        $this->assertDatabaseCount('event_reminders', 0);
        $this->assertDatabaseCount('inbox_notices', 0);
        $this->assertSame(1, PlannerCalendarLink::count());
    }
}
