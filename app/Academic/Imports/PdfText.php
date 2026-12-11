<?php

namespace App\Academic\Imports;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

class PdfText
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    public const MAX_TEXT_BYTES = 200000;

    /** @return array{text: string, pages: int, hash: string} */
    public function extract(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $handle = $path === false ? false : fopen($path, 'rb');
        if ($handle === false) {
            $this->invalid('No pudimos leer el archivo. Volvé a seleccionarlo.');
        }
        $magic = fread($handle, 5);
        fclose($handle);
        if ($file->getSize() > self::MAX_BYTES || $magic !== '%PDF-') {
            $this->invalid('Usá un PDF válido de hasta 10 MB.');
        }
        $info = $this->run(['pdfinfo', '-enc', 'UTF-8', $path], 4, 16000);
        if (! preg_match('/^Pages:\s+(\d+)\s*$/m', $info, $match)) {
            $this->invalid('No pudimos interpretar este PDF. Puede estar dañado o protegido.');
        }
        $pages = (int) $match[1];
        if ($pages < 1 || $pages > 30) {
            $this->invalid('El PDF debe tener entre 1 y 30 páginas. Separá el plan de estudios del resto del documento.');
        }
        if (! preg_match('/^Encrypted:\s+no\s*$/m', $info)) {
            $this->invalid('No se aceptan PDFs cifrados o protegidos con contraseña.');
        }
        $text = $this->run(['pdftotext', '-f', '1', '-l', '30', '-layout', '-nopgbrk', '-enc', 'UTF-8', $path, '-'], 8, self::MAX_TEXT_BYTES);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';

        return ['text' => trim($text), 'pages' => $pages, 'hash' => hash_file('sha256', $path)];
    }

    /** @param list<string> $arguments */
    protected function run(array $arguments, int $seconds, int $budget): string
    {
        // No shell or filename interpolation. Each parser has a CPU/address-space budget.
        $process = new Process(['prlimit', '--as=268435456', '--cpu=6', '--nofile=64', '--', ...$arguments], null, ['LC_ALL' => 'C']);
        $process->setTimeout($seconds);
        $size = 0;
        try {
            $process->run(function (string $type, string $chunk) use (&$size, $budget): void {
                $size += strlen($chunk);
                if ($size > $budget) {
                    throw new \LengthException('PDF output budget exceeded.');
                }
            });
        } catch (\Throwable) {
            $process->stop(0);
            $this->invalid('El PDF excede el tiempo o el tamaño de lectura permitido. Probá con un documento más simple.');
        }
        if (! $process->isSuccessful()) {
            $this->invalid('No pudimos interpretar este PDF. Puede estar dañado o protegido.');
        }

        return $process->getOutput();
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['pdf' => $message]);
    }
}
