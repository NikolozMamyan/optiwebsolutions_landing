<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/** Fichiers CSV lisibles directement dans Excel en français (point-virgule, virgule décimale, UTF-8). */
final class CsvExport
{
    /** @param iterable<array<?scalar>> $rows */
    public function response(string $filename, array $headers, iterable $rows): Response
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\u{feff}");
        foreach ([$headers, ...$rows] as $row) fputcsv($stream, array_map($this->cell(...), $row), ';', '"', '');
        rewind($stream);

        return new Response(stream_get_contents($stream), headers: [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $filename),
        ]);
    }

    private function cell(mixed $value): string
    {
        if (is_float($value)) return number_format($value, 2, ',', '');
        $value = (string) $value;

        // Un tableur exécuterait une cellule commençant par l'un de ces signes comme une formule.
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
