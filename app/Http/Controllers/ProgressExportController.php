<?php

namespace App\Http\Controllers;

use App\Academic\ProgressPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProgressExportController extends Controller
{
    public function __invoke(Request $request, ProgressPdf $pdf): Response
    {
        return response($pdf->download($request->user()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="estuflow-avance-'.now(config('m04.timezone'))->format('Y-m-d').'.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
