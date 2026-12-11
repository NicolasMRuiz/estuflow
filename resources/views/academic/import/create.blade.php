<x-academic-layout title="Cargar mi carrera">
    <x-academic-header title="Tu carrera" :inline-errors="['pdf']" />
    <div class="detail-back"><a class="academic-link" href="{{ route('academic.choose') }}">← Volver a elegir carrera</a></div>
    <section class="academic-intro"><span class="eyebrow">TU PROPIO RECORRIDO</span><h1>Cargar mi carrera</h1><p>Leemos el texto de tu PDF y te mostramos un borrador para corregir. Nada se activa sin tu revisión.</p></section>
    <section class="academic-panel">
        <h2>Un plan personal, sólo para vos</h2>
        <p>No se incorpora al catálogo institucional. La lectura puede omitir o mezclar datos: vas a poder corregir nombre, materias, año, horas y correlativas antes de confirmar.</p>
        <p class="academic-hint">PDF de hasta 10 MB y 30 páginas, sin contraseña. Los documentos escaneados necesitan carga manual: no hacemos OCR ni enviamos tu archivo a servicios de inteligencia artificial. No conservamos el PDF.</p>
        <form method="POST" action="{{ route('academic.import.store') }}" enctype="multipart/form-data" class="personal-import-form" novalidate>
            @csrf
            <label for="plan-pdf">PDF del plan de estudios</label><input id="plan-pdf" type="file" name="pdf" accept="application/pdf,.pdf" required aria-describedby="pdf-help @error('pdf') pdf-error @enderror" @error('pdf') aria-invalid="true" @enderror>
            <p id="pdf-help" class="academic-hint">Elegí sólo el documento académico. Evitá certificados con DNI u otros datos sensibles.</p>
            @error('pdf')<p class="field-error" role="alert" id="pdf-error">{{ $message }}</p>@enderror
            <div class="academic-actions"><x-action type="submit">Leer PDF</x-action><x-action :href="route('academic.choose')" variant="secondary">Cancelar</x-action></div>
        </form>
    </section>
    @if($drafts->isNotEmpty())<section class="academic-panel"><h2>Importaciones pendientes</h2><ul class="course-list">@foreach($drafts as $pending)<li><div><a class="academic-link" href="{{ route('academic.import.review', $pending->id) }}">{{ $pending->proposal['name'] ?: $pending->source_filename }}</a><p class="academic-hint">Borrador privado · vence {{ $pending->expires_at->format('d/m/Y') }}</p></div><form method="POST" action="{{ route('academic.import.cancel', $pending->id) }}">@csrf<x-action type="submit" variant="secondary">Cancelar importación</x-action></form></li>@endforeach</ul></section>@endif
</x-academic-layout>
