<?php

namespace App\Planning;

use App\Calendar\Events;
use App\Models\CalendarEvent;
use App\Models\PlannerAlternative;
use App\Models\PlannerCalendarLink;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlannerEvents
{
    public const TYPES = ['other' => 'Sesión de estudio', 'exam' => 'Examen', 'assignment' => 'Entrega'];

    public function __construct(private Planner $planner, private Events $events) {}

    /** @param array<string, mixed> $input */
    public function schedule(User $user, int $id, array $input): CalendarEvent
    {
        $data = Validator::make($input, [
            'submission_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'confirm' => ['accepted'],
            'plan_course_id' => ['required', 'integer'], 'title' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(array_keys(self::TYPES))], 'start_date' => ['required', 'date_format:Y-m-d'], 'start_time' => ['required', 'date_format:H:i'],
            'end_date' => ['nullable', 'date_format:Y-m-d'], 'end_time' => ['nullable', 'date_format:H:i'],
            'place' => ['nullable', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:4000'],
            'reminder_options' => ['sometimes', 'array', 'max:3'], 'reminder_options.*' => ['string', 'distinct', Rule::in(array_keys(Events::TIMED))], 'email_reminders' => ['sometimes', 'boolean'],
            'user_id' => ['prohibited'], 'study_plan_id' => ['prohibited'], 'academic_enrollment_id' => ['prohibited'], 'schedule_version' => ['prohibited'], 'all_day' => ['prohibited'],
        ], ['confirm.accepted' => 'Confirmá que querés crear este compromiso en tu calendario.'])->validate();
        $options = $data['reminder_options'] ?? [];
        sort($options);
        $payload = ['plan_course_id' => (int) $data['plan_course_id'], 'title' => $data['title'], 'type' => $data['type'], 'all_day' => 0, 'start_date' => $data['start_date'], 'start_time' => $data['start_time'], 'end_date' => $data['end_date'] ?? null, 'end_time' => $data['end_time'] ?? null, 'place' => $data['place'] ?? null, 'description' => $data['description'] ?? null, 'reminder_options' => $options, 'email_reminders' => (bool) ($data['email_reminders'] ?? false)];
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($user, $id, $data, $payload, $hash): CalendarEvent {
            abort_unless($user->hasVerifiedEmail(), 403);
            // Same lock order as AcademicProgress and Events; serializes double clicks.
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $alternative = PlannerAlternative::where('user_id', $user->id)->with('courses')->lockForUpdate()->findOrFail($id);
            if (! $this->planner->writable($user, $alternative)) {
                throw ValidationException::withMessages(['planner' => 'Esta alternativa pertenece a una carrera inactiva. Conservamos sus datos en modo lectura.']);
            }
            $link = PlannerCalendarLink::where('planner_alternative_id', $id)->where('submission_key', $data['submission_key'])->first();
            if ($link) {
                if (! hash_equals($link->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['planner' => 'Este envío ya se utilizó con otros datos. Abrí un nuevo compromiso desde la alternativa.']);
                }
                $event = $link->event;
                if (! $event || $event->trashed()) {
                    throw ValidationException::withMessages(['planner' => 'El compromiso de este envío fue eliminado del calendario. Abrí un nuevo compromiso si querés volver a crearlo.']);
                }

                return $event;
            }
            if ((int) $data['revision'] !== $alternative->revision) {
                throw ValidationException::withMessages(['planner' => 'La alternativa cambió. Volvé a abrirla antes de llevar un compromiso al calendario.']);
            }
            if (! $alternative->courses->contains('id', $payload['plan_course_id'])) {
                throw ValidationException::withMessages(['plan_course_id' => 'Elegí una materia guardada en esta alternativa.']);
            }
            if ($payload['start_date'] < $alternative->starts_on->toDateString() || $payload['start_date'] > $alternative->ends_on->toDateString()) {
                throw ValidationException::withMessages(['start_date' => 'Elegí una fecha dentro del período de esta alternativa.']);
            }
            if ($payload['end_date'] && $payload['end_date'] > $alternative->ends_on->toDateString()) {
                throw ValidationException::withMessages(['end_date' => 'El compromiso debe terminar dentro del período de esta alternativa.']);
            }
            $event = $this->events->save($user, $payload);
            PlannerCalendarLink::create(['planner_alternative_id' => $id, 'submission_key' => $data['submission_key'], 'payload_hash' => $hash, 'calendar_event_id' => $event->id]);

            return $event;
        });
    }
}
