<x-academic-layout title="Planificador">
    <x-academic-header title="Planificador" />
    <section class="academic-intro page-heading">
        <div><p class="auth-eyebrow">Dale forma a lo que viene</p><h1>Tu plan, a tu ritmo.</h1><p>Probá alternativas para un período y elegí qué querés preparar.</p></div>
        @if($active)<x-action :href="route('planner.create')"><x-icon name="calendar" /> Nueva alternativa</x-action>@endif
    </section>
    <p class="academic-hint">Planificar no cambia tu avance ni te inscribe en materias. Las correlativas son una orientación según lo que declaraste.</p>
    @unless($active)<section class="academic-panel"><h2>Primero, tu carrera</h2><p>Confirmá tu configuración académica para crear alternativas. Las que ya guardaste siguen disponibles abajo.</p><x-action :href="route('academic.choose')">Configurar mi carrera</x-action></section>@endunless
    <div class="planner-grid">
        @forelse($alternatives as $alternative)
            <article class="academic-panel planner-card">
                <div class="planner-card-heading"><h2><a class="academic-link" href="{{ route('planner.show', $alternative->id) }}">{{ $alternative->name }}</a></h2>@if($active?->id !== $alternative->academic_enrollment_id)<span class="state-tag uncertain">Sólo lectura</span>@endif</div>
                <p>{{ $alternative->period }} · {{ $alternative->starts_on->format('d/m/Y') }} a {{ $alternative->ends_on->format('d/m/Y') }}</p>
                <p class="academic-hint">{{ \App\Academic\Presentation::career($alternative->studyPlan) }} · {{ $alternative->courses_count }} {{ $alternative->courses_count === 1 ? 'materia' : 'materias' }}</p>
                <a class="academic-link" href="{{ route('planner.show', $alternative->id) }}">Abrir alternativa →</a>
            </article>
        @empty
            <section class="academic-panel empty-state"><x-icon name="spark" /><h2>Un próximo paso posible</h2><p>Guardá una selección de materias, compará opciones y llevá tus compromisos al calendario cuando estés listo.</p>@if($active)<x-action :href="route('planner.create')">Crear mi primera alternativa</x-action>@endif</section>
        @endforelse
    </div>
    {{ $alternatives->links() }}
</x-academic-layout>
