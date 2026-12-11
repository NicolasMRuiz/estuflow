<!doctype html>
<html lang="es"><head><meta charset="utf-8"><title>Tu avance en EstuFlow</title>
<style>
@page { margin:36px 42px 58px; }
body { font-family:"DejaVu Sans",sans-serif; font-size:10px; color:#09263d; line-height:1.5; }
.brand { background:#09263d; color:#fff; padding:24px 26px; border-radius:12px; }
.brand h1 { font-size:28px; margin:0; letter-spacing:-1px; }
.brand span { color:#93e1d2; }
.brand p { color:#c7dedf; margin:4px 0 0; }
.eyebrow { color:#087963; text-transform:uppercase; letter-spacing:2px; font-size:8px; font-weight:bold; margin-top:24px; }
h2 { font-size:23px; letter-spacing:-.6px; margin:4px 0 12px; }
.name { font-size:13px; font-weight:bold; margin-bottom:4px; word-wrap:break-word; }
.meta { color:#596d79; margin:3px 0; word-wrap:break-word; }
.progress { margin:22px 0 18px; background:#f0f6f2; padding:18px; border-radius:10px; }
.progress strong { font-size:22px; color:#087963; }
.track { background:#dde8e0; height:8px; margin-top:12px; border-radius:4px; }
.fill { background:#087963; height:8px; border-radius:4px; }
.totals { width:100%; border-collapse:collapse; margin-bottom:22px; table-layout:fixed; }
.totals td { padding:10px 6px; border-bottom:1px solid #d5e1da; text-align:center; vertical-align:top; color:#596d79; font-size:8px; }
.totals strong { display:block; font-size:16px; color:#09263d; }
h3 { font-size:14px; margin:24px 0 8px; page-break-after:avoid; }
.courses { width:100%; border-collapse:collapse; table-layout:fixed; }
.courses thead { display:table-header-group; }
.courses tr { page-break-inside:avoid; }
.courses th { background:#09263d; color:#fff; font-size:8px; padding:9px 7px; text-align:left; }
.courses td { padding:10px 7px; border-bottom:1px solid #dde5de; vertical-align:top; word-wrap:break-word; font-size:9px; }
.courses tr:nth-child(even) td { background:#f5f7f3; }
.courses .number { text-align:right; }
.note { color:#596d79; margin-top:24px; font-size:8px; border-top:1px solid #dde5de; padding-top:12px; }
</style></head><body>
<div class="brand"><h1>Estu<span>Flow</span></h1><p>Tu camino, a tu ritmo.</p></div>
<p class="eyebrow">Tu recorrido académico</p><h2>Cada paso cuenta.</h2>
<p class="name">{{ $name }}</p><p class="meta">{{ $career }}</p><p class="meta">{{ $plan }}</p><p class="meta">Emitido el {{ $issued }} · Buenos Aires</p>
@if($personal)<p class="meta">Plan personal revisado por vos. No forma parte del catálogo institucional verificado.</p>@endif
<div class="progress"><strong>{{ $counts['percentage'] }} %</strong> de tu carrera<br>{{ $counts['approved'] }} de {{ $counts['total'] }} materias aprobadas<div class="track"><div class="fill" style="width:{{ $counts['percentage'] }}%"></div></div></div>
<table class="totals"><tr>@foreach(\App\Academic\Presentation::PLURALS as $key => $label)<td><strong>{{ $counts[$key] }}</strong>{{ \App\Academic\Presentation::countLabel($key, $counts[$key]) }}</td>@endforeach</tr></table>
@foreach($years as $year => $courses)<h3>Año {{ $year }}</h3><table class="courses"><thead><tr><th style="width:10%">Código</th><th style="width:36%">Materia</th><th style="width:19%">Estado</th><th style="width:23%">Aprobación</th><th class="number" style="width:12%">Horas</th></tr></thead><tbody>
@foreach($courses as $course)<tr><td>{{ $course['code'] }}</td><td>{{ $course['name'] }}</td><td>{{ $course['status'] }}</td><td>{{ $course['method'] }}</td><td class="number">{{ $course['hours'] ?? 'Sin dato' }}</td></tr>@endforeach
</tbody></table>@endforeach
<p class="note">Este informe refleja los estados y métodos de aprobación que declaraste en EstuFlow al emitirlo. Final pendiente significa cursada aprobada. Final y promoción cuentan como aprobación. Las horas corresponden al total del plan, cuando ese dato está disponible. No es un certificado académico ni reemplaza las constancias, los requisitos o las decisiones de tu institución.</p>
</body></html>
