<?php

namespace App\Calendar;

use App\Models\CalendarEvent;
use App\Models\EventReminder;

class ReminderSummary
{
    public function __construct(private Events $events) {}

    /** @return array<int, array{label: string, when: string, internal: string, email: string}> */
    public function forEvent(CalendarEvent $event): array
    {
        $scheduled = EventReminder::where('calendar_event_id', $event->id)
            ->where('user_id', $event->user_id)
            ->where('version', $event->schedule_version)->get()->keyBy('offset');
        $choices = $event->all_day ? Events::ALL_DAY : Events::TIMED;
        $rows = [];
        foreach ($choices as $offset => $label) {
            if (! in_array($offset, $event->reminder_options, true)) {
                continue;
            }
            $reminder = $scheduled->get($offset);
            $rows[] = [
                'label' => $label,
                'when' => $this->events->due($event, $offset)->setTimezone(config('m04.timezone'))->format('d/m/Y · H:i'),
                'internal' => $this->internalLabel($reminder),
                'email' => $event->email_reminders ? $this->emailLabel($reminder) : 'Desactivado para este evento.',
            ];
        }

        return $rows;
    }

    private function internalLabel(?EventReminder $reminder): string
    {
        if (! $reminder) {
            return 'No programado: ese horario ya había pasado al guardar.';
        }
        if ($reminder->internal_status === 'pending' && $reminder->useful_until->lte(now())) {
            return 'Vencido. No se generarán avisos atrasados.';
        }

        return match ($reminder->internal_status) {
            'pending' => $reminder->due_at->gt(now()) ? 'Programado.' : 'Pendiente de aparecer en Notificaciones.',
            'delivered' => 'Disponible en Notificaciones.',
            'cancelled' => 'Cancelado.',
            'expired' => 'Vencido. No se generarán avisos atrasados.',
            default => 'Sin programación activa.',
        };
    }

    private function emailLabel(?EventReminder $reminder): string
    {
        if (! $reminder) {
            return 'Sin envío: ese horario no se programó.';
        }
        if (in_array($reminder->email_status, ['pending', 'queued']) && $reminder->useful_until->lte(now())) {
            return 'Vencido. No se enviará un email atrasado.';
        }

        return match ($reminder->email_status) {
            'off' => 'Desactivado para este evento.',
            'pending' => 'Programado.',
            'queued', 'sending' => 'En proceso de envío.',
            'sent' => 'Aceptado por el servicio de correo. La entrega final depende del proveedor.',
            'budget' => 'No enviado: se alcanzó el cupo diario de recordatorios.',
            'failed' => 'No enviado: el servicio de correo no confirmó el envío.',
            'uncertain' => 'Envío sin confirmación. No se reintentará para evitar duplicados.',
            'cancelled' => 'Cancelado.',
            'expired' => 'Vencido. No se enviará un email atrasado.',
            default => 'Sin envío programado.',
        };
    }
}
