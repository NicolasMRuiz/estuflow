<?php

namespace App\Http\Controllers;

use App\Academic\Imports\PersonalPlans;
use App\Academic\Imports\Proposal;
use App\Models\PersonalPlanImport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PersonalPlanImportController extends Controller
{
    public function __construct(private PersonalPlans $plans) {}

    public function create(Request $request): View
    {
        return view('academic.import.create', ['drafts' => PersonalPlanImport::where('user_id', $request->user()->id)->where('status', 'draft')->where('expires_at', '>', now())->latest()->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['pdf' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:10240'], 'user_id' => ['prohibited'], 'study_plan_id' => ['prohibited']]);
        $draft = $this->plans->upload($request->user(), $request->file('pdf'));

        return to_route('academic.import.review', $draft->id);
    }

    public function review(Request $request, string $import): View|RedirectResponse
    {
        $draft = $this->plans->owned($request->user(), $import);
        if ($draft->status === 'confirmed') {
            return to_route('academic.choose')->with('status', 'Ese plan personal ya fue confirmado. Podés seleccionarlo entre tus carreras.');
        }
        abort_unless($draft->status === 'draft' && $draft->expires_at->isFuture(), 410, 'Este borrador venció o fue cancelado.');
        $oldRows = $request->old('courses', $draft->proposal['courses']);
        $rows = [];
        foreach (is_array($oldRows) ? array_slice($oldRows, 0, 100) : $draft->proposal['courses'] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $rows[] = array_map(fn ($value) => is_scalar($value) || $value === null ? $value : '', array_intersect_key($row, Proposal::blank()));
        }
        $name = $request->old('name', $draft->proposal['name']);

        return view('academic.import.review', ['draft' => $draft, 'editRows' => $rows, 'editName' => is_string($name) ? $name : $draft->proposal['name']]);
    }

    public function save(Request $request, string $import): RedirectResponse
    {
        $confirm = $request->input('action') === 'confirm';
        $draft = $this->plans->revise($request->user(), $import, $request->all(), $confirm, $request->input('action') === 'add');
        if ($draft->status === 'confirmed') {
            $request->session()->forget('academic.review');

            return to_route('academic.draft')->with('status', 'Tu plan personal quedó preparado. Ahora revisá tu avance y confirmá la configuración para usarlo. La carrera anterior se conserva hasta entonces.');
        }

        return to_route('academic.import.review', $draft->id)->with('status', 'Revisión guardada. Todavía no creamos ni activamos una carrera.');
    }

    public function cancel(Request $request, string $import): RedirectResponse
    {
        $this->plans->cancel($request->user(), $import);

        return to_route('academic.choose')->with('status', 'Cancelaste la importación. Tu carrera y avance se conservan.');
    }
}
