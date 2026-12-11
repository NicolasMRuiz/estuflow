<x-academic-layout title="Revisar mi PDF">
    <x-academic-header title="Tu carrera" />
    <div class="detail-back"><a class="academic-link" href="{{ route('academic.import.create') }}">← Volver a las importaciones</a></div>
    <section class="academic-intro"><span class="eyebrow">ESTO LEÍMOS DE TU PDF</span><h1>Revisá tu plan</h1><p>{{ $draft->proposal['notice'] }}</p></section>
    <p class="academic-notice">Este borrador es privado y no modifica tu carrera actual. Fuente: {{ $draft->source_filename }} · {{ $draft->page_count }} páginas. Vence el {{ $draft->expires_at->format('d/m/Y') }}.</p>
    <details class="source-details"><summary>Ver el texto leído del PDF</summary><pre class="import-source-text">{{ $draft->extracted_text ?: 'No se encontró texto legible.' }}</pre></details>
    <form method="POST" action="{{ route('academic.import.save', $draft->id) }}" class="personal-import-form" novalidate data-academic-form>
        @csrf
        <input type="hidden" name="revision" value="{{ $draft->revision }}">
        <section class="academic-panel"><h2>Nombre de tu carrera</h2><label for="import-name">Carrera</label><input id="import-name" name="name" value="{{ $editName }}" maxlength="200" required @error('name') aria-invalid="true" aria-describedby="import-name-error" @enderror>@error('name')<p id="import-name-error" class="field-error" role="alert">{{ $message }}</p>@enderror
            <p class="academic-hint">No deducimos el año de ingreso, el régimen de aprobación ni requisitos generales del instituto. Se mostrarán como información no disponible.</p>
        </section>
        @foreach($editRows as $index => $row)
            <fieldset class="academic-panel import-course"><legend class="academic-legend">Materia {{ $index + 1 }}</legend><p class="academic-hint">Para quitar una fila, vaciá todos sus campos. Las filas vacías se omiten al confirmar.</p>
                <div class="import-course-fields">
                    <div><label for="import-code-{{ $index }}">Código</label><input id="import-code-{{ $index }}" name="courses[{{ $index }}][code]" value="{{ $row['code'] ?? '' }}" maxlength="30" aria-describedby="code-help-{{ $index }}"><p id="code-help-{{ $index }}" class="academic-hint">Único en este plan. Si no hay código, asigná uno propio.</p></div>
                    <div><label for="import-subject-{{ $index }}">Nombre de la materia</label><input id="import-subject-{{ $index }}" name="courses[{{ $index }}][name]" value="{{ $row['name'] ?? '' }}" maxlength="200"></div>
                    <div><label for="import-year-{{ $index }}">Año de la carrera</label><select id="import-year-{{ $index }}" name="courses[{{ $index }}][year]"><option value="">Elegí un año</option>@foreach(range(1,10) as $year)<option value="{{ $year }}" @selected(($row['year'] ?? '') == $year)>Año {{ $year }}</option>@endforeach</select></div>
                    <div><label for="import-hours-{{ $index }}">Horas totales (opcional)</label><input id="import-hours-{{ $index }}" name="courses[{{ $index }}][hours]" type="number" min="1" max="9999" value="{{ $row['hours'] ?? '' }}"><p class="academic-hint">Sólo horas totales de esta materia. No créditos ni horas semanales. Vacío significa sin información.</p></div>
                </div>
                <details><summary>Correlativas de esta materia (opcional)</summary><p class="academic-hint">Escribí códigos de otras filas separados por comas. No se infieren reglas del PDF.</p>
                    <label for="import-coursework-{{ $index }}">Para cursar: materias con cursada aprobada</label><input id="import-coursework-{{ $index }}" name="courses[{{ $index }}][coursework]" value="{{ $row['coursework'] ?? '' }}" maxlength="2000">
                    <label for="import-finals-{{ $index }}">Para cursar: materias aprobadas por final o promoción</label><input id="import-finals-{{ $index }}" name="courses[{{ $index }}][finals]" value="{{ $row['finals'] ?? '' }}" maxlength="2000">
                    <label for="import-exam-{{ $index }}">Para rendir final: materias aprobadas por final o promoción</label><input id="import-exam-{{ $index }}" name="courses[{{ $index }}][exam]" value="{{ $row['exam'] ?? '' }}" maxlength="2000">
                    <label class="checkbox-label"><input type="checkbox" name="courses[{{ $index }}][requirements_known]" value="1" @checked($row['requirements_known'] ?? false)>Revisé todas las correlativas de esta materia; los campos vacíos significan que no tiene requisitos específicos.</label><p class="academic-hint">Si no marcás esta confirmación, mostraremos “sin información” en lugar de asumir que no hay correlativas.</p>
                </details>
                @foreach($errors->get('courses.'.$index.'.*') as $messages)@foreach($messages as $message)<p class="field-error" role="alert">{{ $message }}</p>@endforeach @endforeach
            </fieldset>
        @endforeach
        <div class="academic-actions"><x-action type="submit" name="action" value="save" variant="secondary">Guardar revisión</x-action><x-action type="submit" name="action" value="add" variant="secondary">Agregar cinco filas</x-action></div>
        <section class="academic-panel"><h2>Confirmar este plan personal</h2><p>Revisá códigos, años y materias contra tu fuente. Después vas a cargar tu avance y confirmar el cambio de carrera en el resumen habitual.</p><label class="checkbox-label"><input type="checkbox" name="personal_confirmation" value="1">Revisé los datos. Entiendo que es un plan personal, sin validación institucional, y que no publica esta carrera para otras personas.</label><div class="academic-actions"><x-action type="submit" name="action" value="confirm">Confirmar plan y cargar mi avance</x-action><x-action type="submit" form="cancel-import" variant="secondary">Cancelar importación</x-action></div></section>
    </form>
    <form id="cancel-import" method="POST" action="{{ route('academic.import.cancel', $draft->id) }}">@csrf</form>
</x-academic-layout>
