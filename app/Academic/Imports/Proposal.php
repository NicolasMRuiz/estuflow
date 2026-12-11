<?php

namespace App\Academic\Imports;

use Illuminate\Support\Str;

class Proposal
{
    /** @return array<string, mixed> */
    public function fromText(string $text): array
    {
        $courses = [];
        $name = '';
        $year = null;
        $header = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($name === '' && preg_match('/^(?:carrera\s*:\s*|título\s*:\s*)(.{4,180})$/ui', $line, $match)) {
                $name = trim($match[1]);
            }
            if (preg_match('/^(?:año\s*([1-9]|10)|([1-9]|10)\s*[º°o]?\s*año)\b/ui', $line, $match)) {
                $year = (int) ($match[1] ?: ($match[2] ?? 0));

                continue;
            }
            // Only an explicit row boundary and code qualify. Prose is never made into a subject.
            $cells = preg_split('/\s*[|;\t]\s*|\s{2,}/u', $line) ?: [];
            $mapped = [];
            $labels = ['codigo' => 'code', 'ano' => 'year', 'materia' => 'name', 'asignatura' => 'name', 'horas totales' => 'hours', 'cursadas aprobadas para cursar' => 'coursework', 'finales aprobados para cursar' => 'finals', 'finales aprobados para rendir' => 'exam'];
            foreach ($cells as $position => $cell) {
                $label = Str::ascii(Str::lower(trim($cell)));
                if (isset($labels[$label])) {
                    $mapped[$labels[$label]] = $position;
                }
            }
            if (isset($mapped['code'], $mapped['name'])) {
                $header = $mapped;

                continue;
            }
            if ($header !== [] && isset($cells[$header['code']], $cells[$header['name']])) {
                $row = self::blank();
                foreach ($header as $field => $position) {
                    $row[$field] = trim($cells[$position] ?? '');
                }
                $row['year'] = preg_match('/^(?:[1-9]|10)$/', $row['year'] ?? '') ? (int) $row['year'] : $year;
                $row['hours'] = preg_match('/^[1-9][0-9]{0,3}$/', $row['hours'] ?? '') ? (int) $row['hours'] : null;
                if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,29}$/', $row['code']) && preg_match('/\p{L}/u', $row['name']) && mb_strlen($row['name']) <= 200) {
                    $courses[] = $row;
                }
                if (count($courses) >= 100) {
                    break;
                }

                continue;
            }
            if (count($cells) < 2 || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,29}$/', $cells[0])) {
                continue;
            }
            $rowYear = $year;
            $code = array_shift($cells);
            if (preg_match('/^(?:[1-9]|10)$/', $cells[0]) && count($cells) >= 2) {
                $rowYear = (int) array_shift($cells);
            }
            $subject = trim($cells[0]);
            if (mb_strlen($subject) < 3 || mb_strlen($subject) > 200 || ! preg_match('/\p{L}/u', $subject) || in_array(Str::lower($code), ['codigo', 'código', 'cod', 'año', 'materia', 'total'], true)) {
                continue;
            }
            $hours = null;
            // A number alone is ambiguous (hours, credits, correlatives). Only an explicit unit is read.
            foreach (array_slice($cells, 1) as $cell) {
                if (preg_match('/^(\d{1,4})\s*(?:h|hs|horas)\.?$/ui', $cell, $hoursMatch) && (int) $hoursMatch[1] > 0) {
                    $hours = (int) $hoursMatch[1];
                }
            }
            if (! array_any($courses, fn (array $row): bool => $row['code'] === $code)) {
                $courses[] = [...self::blank(), 'code' => $code, 'name' => $subject, 'year' => $rowYear, 'hours' => $hours];
            }
            if (count($courses) >= 100) {
                break;
            }
        }
        $notice = $text === '' ? 'El PDF no contiene texto legible. Puede ser una imagen escaneada; no hicimos OCR. Podés completar el borrador a mano.' : ($courses === [] ? 'No reconocimos filas de un plan de estudios. El archivo podría ser de otro tema. No se creó ninguna carrera: podés completar el borrador a mano o cancelarlo.' : 'Reconocimos posibles materias. Revisá cada fila: el texto del PDF puede tener columnas mezcladas. Las correlativas sólo se proponen con encabezados inequívocos y siempre requieren tu revisión. Las modalidades no se deducen.');

        return ['name' => $name, 'courses' => $courses ?: [self::blank()], 'notice' => $notice];
    }

    /** @return array<string, mixed> */
    public static function blank(): array
    {
        return ['code' => '', 'name' => '', 'year' => null, 'hours' => null, 'requirements_known' => false, 'coursework' => '', 'finals' => '', 'exam' => ''];
    }
}
