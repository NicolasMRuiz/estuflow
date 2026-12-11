<x-academic-layout :title="$event->title"><x-academic-header title="Calendario" /><div class="detail-back"><a class="academic-link" href="{{ route('calendar.index', $context) }}">← Volver al calendario</a></div>
<section class="academic-panel event-detail"><span class="status-pill">{{ \App\Calendar\Events::TYPES[$event->type] }}</span><h1 tabindex="-1" data-page-focus>{{ $event->title }}</h1><p class="event-when">{{ $event->whenLabel() }}</p><p class="academic-hint">Horarios de Buenos Aires</p>@if($event->course)<p><strong>Materia:</strong> {{ $event->course->display_name }}</p>@endif @if($event->place)<p><strong>Lugar:</strong> {{ $event->place }}</p>@endif @if($event->description)<p class="plain-content">{{ $event->description }}</p>@endif
<section aria-labelledby="event-reminders-heading" class="reminder-summary">
    <h2 id="event-reminders-heading">Tus recordatorios</h2>
    @forelse($reminders as $reminder)
        <article class="reminder-summary-item">
            <h3>{{ $reminder['label'] }}</h3>
            <p class="academic-hint">{{ $reminder['when'] }} · Buenos Aires</p>
            <p><strong>En EstuFlow:</strong> {{ $reminder['internal'] }}</p>
            <p><strong>Por email:</strong> {{ $reminder['email'] }}</p>
        </article>
    @empty
        <p><strong>En EstuFlow:</strong> este evento no tiene avisos programados.</p>
        <p><strong>Por email:</strong> no hay envíos programados para este evento.</p>
        <p class="academic-hint">Podés editarlo y elegir cuándo querés que te recordemos. Guardar un evento en el calendario no genera un aviso inmediato.</p>
    @endforelse
    <p class="academic-hint">Los avisos se generan al llegar el horario elegido y quedan en Notificaciones para cuando vuelvas. La campana se actualiza cada minuto con la página visible. No son alertas del sistema. En esta instalación local requieren que el equipo y EstuFlow estén en funcionamiento.</p>
    <a class="academic-link" href="{{ route('inbox.index', ['type' => 'reminder']) }}">Ver mis recordatorios en Notificaciones →</a>
</section>
<div class="form-actions"><x-action id="editar-evento" :href="route('calendar.edit', ['event' => $event->id] + $context)">Editar evento</x-action><x-action variant="secondary" :href="route('calendar.delete', ['event' => $event->id] + $context)">Eliminar evento</x-action></div></section></x-academic-layout>
