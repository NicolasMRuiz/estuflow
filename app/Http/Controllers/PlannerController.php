<?php

namespace App\Http\Controllers;

use App\Academic\AcademicProgress;
use App\Http\Requests\PlannerRequest;
use App\Models\PlannerAlternative;
use App\Planning\Planner;
use App\Planning\PlannerEvents;
use App\Planning\PlannerOverview;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PlannerController extends Controller
{
    public function __construct(private Planner $planner, private AcademicProgress $progress, private PlannerOverview $overview) {}

    public function index(Request $request): View
    {
        $active = $this->progress->active($request->user());

        return view('planner.index', ['active' => $active?->completed_at && ! $active->is_candidate ? $active : null, 'alternatives' => PlannerAlternative::where('user_id', $request->user()->id)->with('studyPlan.career')->withCount('courses')->orderByDesc('updated_at')->orderByDesc('id')->paginate(12)]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $active = $this->progress->active($request->user());
        if (! $active?->completed_at || $active->is_candidate) {
            return to_route('academic.choose')->with('status', 'Confirmá tu carrera para empezar a planificar.');
        }

        return $this->form($request, new PlannerAlternative(['starts_on' => now(config('m04.timezone'))->startOfMonth(), 'ends_on' => now(config('m04.timezone'))->endOfYear()]));
    }

    public function store(PlannerRequest $request): RedirectResponse
    {
        $alternative = $this->planner->save($request->user(), $request->validated());

        return to_route('planner.show', $alternative->id)->with('status', 'Alternativa guardada. Tu avance académico no cambió.');
    }

    public function show(Request $request, int $planner): View
    {
        $alternative = $this->planner->own($request->user(), $planner);
        $enrollment = $alternative->enrollment->load(['plan.career', 'plan.courses.requirements.requiredCourse', 'plan.courses.specialRules', 'plan.yearRules', 'progress']);

        return view('planner.show', ['alternative' => $alternative, 'writable' => $this->planner->writable($request->user(), $alternative), 'overview' => $this->overview->forAlternative($alternative, $enrollment), 'links' => $alternative->calendarLinks()->with('event')->latest()->limit(20)->get()]);
    }

    public function edit(Request $request, int $planner): View|RedirectResponse
    {
        $alternative = $this->planner->own($request->user(), $planner);
        if (! $this->planner->writable($request->user(), $alternative)) {
            return to_route('planner.show', $planner)->with('status', 'Esta alternativa se conserva en modo lectura porque cambiaste de carrera.');
        }

        return $this->form($request, $alternative);
    }

    private function form(Request $request, PlannerAlternative $alternative): View
    {
        $enrollment = $this->planner->active($request->user());
        $data = $request->validate(['year' => ['nullable', 'integer', 'between:1,10']]);

        return view('planner.form', ['alternative' => $alternative, 'enrollment' => $enrollment, 'overview' => $this->overview->forCourses($enrollment, $enrollment->plan->courses), 'year' => (string) ($data['year'] ?? ''), 'selected' => $alternative->exists ? $alternative->courses->modelKeys() : []]);
    }

    public function update(PlannerRequest $request, int $planner): RedirectResponse
    {
        $alternative = $this->planner->save($request->user(), $request->validated(), $planner);

        return to_route('planner.show', $alternative->id)->with('status', 'Cambios guardados. Tu avance académico no cambió.');
    }

    public function confirm(Request $request, int $planner): View|RedirectResponse
    {
        $alternative = $this->planner->own($request->user(), $planner);
        if (! $this->planner->writable($request->user(), $alternative)) {
            return to_route('planner.show', $planner)->with('status', 'Las alternativas de carreras inactivas se conservan en modo lectura.');
        }

        return view('planner.delete', ['alternative' => $alternative]);
    }

    public function destroy(Request $request, int $planner): RedirectResponse
    {
        $data = $request->validate(['confirm' => ['accepted'], 'revision' => ['required', 'integer', 'min:1'], 'user_id' => ['prohibited']]);
        $this->planner->delete($request->user(), $planner, (int) $data['revision']);

        return to_route('planner.index')->with('status', 'Alternativa eliminada. Los compromisos que ya creaste siguen en tu calendario.');
    }

    public function eventForm(Request $request, int $planner): View|RedirectResponse
    {
        $alternative = $this->planner->own($request->user(), $planner);
        if (! $this->planner->writable($request->user(), $alternative)) {
            return to_route('planner.show', $planner)->with('status', 'Esta alternativa se conserva en modo lectura porque cambiaste de carrera.');
        }

        return view('planner.event', ['alternative' => $alternative, 'submissionKey' => (string) Str::uuid(), 'types' => PlannerEvents::TYPES]);
    }

    public function event(Request $request, int $planner, PlannerEvents $events): RedirectResponse
    {
        $event = $events->schedule($request->user(), $planner, $request->all());

        return to_route('calendar.show', $event->id)->with('status', 'Compromiso creado desde el Planificador. Tu avance no cambió. Revisá los horarios y canales de los recordatorios.');
    }
}
