@props(['conditions'])
<ul class="course-list">@foreach($conditions as $condition)<li><a class="academic-link" href="{{ route('career.detail', $condition['course']->id) }}">{{ $condition['course']->display_name }}</a><span class="state-tag {{ $condition['state'] }}">{{ \App\Academic\Advisory::LABELS[$condition['state']] }}</span></li>@endforeach</ul>
@if(collect($conditions)->contains('state', 'uncertain'))<p class="academic-hint">Por confirmar: no especificaste el método de alguna aprobación. Final y promoción cumplen este requisito por igual.</p>@endif
