<?php

namespace App\Academic;

use App\Models\User;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\DB;

class ProgressPdf
{
    public function __construct(private AcademicProgress $progress) {}

    /** @return array<string, mixed> */
    public function snapshot(User $user): array
    {
        // Progress writes lock this account too, so the document has one consistent snapshot.
        return DB::transaction(function () use ($user): array {
            $account = User::whereKey($user->id)->sharedLock()->firstOrFail();
            $enrollment = $this->progress->active($account);
            abort_unless($enrollment?->completed_at !== null, 403);
            $rows = $enrollment->progress->keyBy('plan_course_id');
            $years = [];
            foreach ($enrollment->plan->courses->sortBy('catalog_order') as $course) {
                $row = $rows->get($course->id) ?? throw new \LogicException('El avance requiere una fila por materia.');
                $years[$course->academic_year][] = ['code' => $course->code, 'name' => $course->display_name, 'hours' => $course->hours,
                    'status' => AcademicProgress::STATUSES[$row->status],
                    'method' => $row->status === 'approved' ? AcademicProgress::METHODS[$row->approval_method ?? 'unspecified'] : '—'];
            }

            return [
                'name' => $account->name,
                'career' => Presentation::career($enrollment->plan),
                'plan' => Presentation::plan($enrollment->plan),
                'personal' => $enrollment->plan->owner_user_id !== null,
                'issued' => now(config('m04.timezone'))->format('d/m/Y H:i'),
                'counts' => $this->progress->summary($enrollment),
                'years' => $years,
            ];
        });
    }

    public function download(User $user): string
    {
        $data = $this->snapshot($user);
        $options = new Options;
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setAllowedProtocols([]);
        $options->setChroot([resource_path('views/academic')]);
        $options->setIsFontSubsettingEnabled(true);
        $options->setLogOutputFile('');
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4', 'portrait');
        $pdf->loadHtml(view('academic.export', $data)->render(), 'UTF-8');
        $pdf->render();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $pdf->getCanvas()->page_text(42, 807, 'EstuFlow  |  Tu espacio académico', $font, 8, [0.35, 0.42, 0.46]);
        $pdf->getCanvas()->page_text(450, 807, '{PAGE_NUM} / {PAGE_COUNT}', $font, 8, [0.35, 0.42, 0.46]);

        return $pdf->output();
    }
}
