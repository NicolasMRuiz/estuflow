<?php

namespace Tests\Feature;

use App\Academic\ProgressPdf;
use App\Models\CourseProgress;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ProgressExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_requires_verified_account_and_confirmed_career(): void
    {
        $this->get(route('career.export'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())->get(route('career.export'))->assertRedirect(route('verification.notice'));
        $this->actingAs(User::factory()->create())->get(route('career.export'))->assertRedirect(route('academic.choose'));
    }

    public function test_download_is_a_real_branded_private_pdf_with_current_owned_progress(): void
    {
        $user = User::factory()->create(['name' => 'María de Prueba']);
        $enrollment = $this->configureAcademic($user);
        $rows = $enrollment->progress->take(3)->values();
        $rows[0]->update(['status' => 'approved', 'approval_method' => 'promotion']);
        $rows[1]->update(['status' => 'approved', 'approval_method' => 'final']);
        $rows[2]->update(['status' => 'regularized']);
        $other = User::factory()->create(['name' => 'Otra persona privada']);
        $this->configureAcademic($other);
        $this->actingAs($user);
        $this->get(route('career.index'))->assertSee('Descargar avance (PDF)');
        $before = CourseProgress::orderBy('id')->get()->toJson();
        $response = $this->get(route('career.export', ['user_id' => $other->id, 'plan_id' => 999]))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment; filename="estuflow-avance-', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $text = $this->text($response->getContent());
        foreach (['EstuFlow', 'Cada paso cuenta.', 'María de Prueba', '2 de 23 materias aprobadas', 'Promoción', 'Final pendiente', 'No es un certificado académico'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        $this->assertStringNotContainsString($other->name, $text);
        $this->assertSame($before, CourseProgress::orderBy('id')->get()->toJson());
        $this->assertGreaterThan(1, substr_count($text, "\f"));
    }

    public function test_snapshot_is_bounded_and_user_content_stays_text_in_the_template(): void
    {
        $user = User::factory()->create(['name' => '<img src="http://127.0.0.1/private"> & Nicolás']);
        $this->configureAcademic($user);
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $data = app(ProgressPdf::class)->snapshot($user);
        $this->assertLessThanOrEqual(16, count($queries));
        $this->assertFalse(collect($queries)->contains(fn ($sql) => preg_match('/^\s*(insert|update|delete|truncate)\b/i', $sql) === 1));
        $html = view('academic.export', $data)->render();
        $this->assertStringContainsString('&lt;img', $html);
        $this->assertStringNotContainsString('<img src="http://127.0.0.1/private">', $html);
        $this->assertSame(23, array_sum(array_map('count', $data['years'])));
    }

    public function test_export_limit_is_per_account_and_does_not_generate_unlimited_documents(): void
    {
        $user = User::factory()->create();
        $this->configureAcademic($user);
        $this->actingAs($user);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->get(route('career.export'))->assertOk();
        }
        $this->get(route('career.export'))->assertSessionHasErrors('auth');
        $other = User::factory()->create();
        $this->configureAcademic($other);
        $this->actingAs($other)->get(route('career.export'))->assertOk();
    }

    private function text(string $pdf): string
    {
        $path = tempnam(sys_get_temp_dir(), 'estuflow-export-');
        try {
            file_put_contents($path, $pdf);
            $process = new Process(['pdftotext', '-layout', $path, '-']);
            $process->setTimeout(5);
            $process->mustRun();

            return preg_replace('/[ \t]+/', ' ', $process->getOutput());
        } finally {
            unlink($path);
        }
    }
}
