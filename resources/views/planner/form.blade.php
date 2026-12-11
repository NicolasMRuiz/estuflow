<x-academic-layout :title="$alternative->exists ? 'Editar alternativa' : 'Nueva alternativa'">
    <x-academic-header title="Planificador" :inline-errors="['name', 'period', 'starts_on', 'ends_on', 'weekly_hours', 'note', 'course_ids']" />
    <div class="detail-back"><a class="academic-link" href="{{ $alternative->exists ? route('planner.show', $alternative->id) : route('planner.index') }}">← Volver sin guardar</a></div>
    <section class="academic-intro"><p class="auth-eyebrow">Un paso posible</p><h1>{{ $alternative->exists ? 'Editar alternativa' : 'Nueva alternativa' }}</h1><p>{{ \App\Academic\Presentation::career($enrollment->plan) }}. Esta selección no modifica tu avance ni confirma una inscripción.</p></section>
    <form method="GET" action="{{ $alternative->exists ? route('planner.edit', $alternative->id) : route('planner.create') }}" class="academic-panel m04-filters">
        <label for="planner-year">Ver año</label><select id="planner-year" name="year"><option value="">Todos</option>@foreach($enrollment->plan->courses->pluck('academic_year')->unique()->sort() as $availableYear)<option value="{{ $availableYear }}" @selected($year === (string) $availableYear)>{{ $availableYear }}.º año</option>@endforeach</select><x-action type="submit" variant="secondary">Filtrar</x-action><p class="academic-hint">El filtro recarga la selección guardada. Guardá tus cambios antes de cambiarlo.</p>
    </form>
    @php
        $chosen = is_array(old('course_ids', $selected)) ? array_map('intval', array_filter(old('course_ids', $selected), fn($id) => is_scalar($id))) : [];
        $visible = $enrollment->plan->courses->when($year !== '', fn($courses) => $courses->where('academic_year', (int) $year));
    @endphp
    <form class="academic-panel planner-form" method="POST" action="{{ $alternative->exists ? route('planner.update', $alternative->id) : route('planner.store') }}" data-academic-form novalidate>
        @csrf<input type="hidden" name="enrollment_id" value="{{ $enrollment->id }}">@if($alternative->exists)<input type="hidden" name="revision" value="{{ $alternative->revision }}">@endif
        <div class="planner-fields"><x-field name="name" label="Nombre de la alternativa" :value="$alternative->name" maxlength="100" placeholder="Por ejemplo, un paso a la vez" /><x-field name="period" label="Nombre del período" :value="$alternative->period" maxlength="80" placeholder="Por ejemplo, primer cuatrimestre 2027" /><x-field name="starts_on" label="Desde" type="date" :value="$alternative->starts_on->toDateString()" /><x-field name="ends_on" label="Hasta" type="date" :value="$alternative->ends_on->toDateString()" /></div>
        <x-field name="weekly_hours" label="Horas personales disponibles por semana (opcional)" type="number" :required="false" :value="$alternative->weekly_hours === null ? '' : (string) $alternative->weekly_hours" min="1" max="168" hint="Es tu disponibilidad estimada. No representa el horario oficial de cursada." />
        <fieldset class="planner-selection" aria-describedby="planner-selection-hint course_ids-error"><legend><h2>Materias para esta alternativa</h2></legend><p class="academic-hint" id="planner-selection-hint">Podés elegir aunque falten condiciones declaradas. Revisá las correlativas con el instituto. Seleccionar una materia no la marca cursando ni aprobada.</p><x-inline-error name="course_ids" />
            @foreach($enrollment->plan->courses->whereNotIn('id', $visible->modelKeys()) as $hiddenCourse)@if(in_array($hiddenCourse->id, $chosen, true))<input type="hidden" name="course_ids[]" value="{{ $hiddenCourse->id }}">@endif @endforeach
            @foreach($visible->groupBy('academic_year') as $academicYear => $courses)
                <h3>{{ $academicYear }}.º año</h3><div class="planner-course-list">
                @foreach($courses as $course)
                    @php($guidance = $overview['guidance'][$course->id])
                    <div class="planner-course-choice"><label class="planner-course-label"><input type="checkbox" name="course_ids[]" value="{{ $course->id }}" @checked(in_array($course->id, $chosen, true))><span><strong>{{ $course->display_name }}</strong><small>{{ $course->hours === null ? 'Horas sin informar' : $course->hours.' horas del plan' }} · {{ $overview['statuses'][$overview['progressRows']->get($course->id)?->status ?? 'pending'] }}</small></span></label><div class="planner-course-guidance"><span class="state-tag {{ $guidance['enrollment'] }}">Para cursar: {{ \App\Academic\Advisory::LABELS[$guidance['enrollment']] }}</span><a class="academic-link" href="{{ route('career.detail', $course->id).'#para-cursar' }}">Ver correlativas de {{ $course->display_name }}</a></div></div>
                @endforeach
                </div>
            @endforeach
        </fieldset>
        <div class="form-field"><label for="note">Notas para vos (opcional)</label><textarea id="note" name="note" rows="4" maxlength="2000" aria-describedby="note-error">{{ is_string(old('note', $alternative->note)) ? old('note', $alternative->note) : '' }}</textarea><x-inline-error name="note" /></div>
        <div class="form-actions"><x-action type="submit">Guardar alternativa</x-action><x-action variant="secondary" :href="$alternative->exists ? route('planner.show', $alternative->id) : route('planner.index')">Cancelar</x-action></div>
    </form>
</x-academic-layout>
