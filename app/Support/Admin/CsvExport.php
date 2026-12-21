<?php

namespace App\Support\Admin;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export CSV d'une liste de l'administration, lisible par Excel en français : UTF-8 avec BOM, séparateur « ; ».
 * Une cellule qui commencerait par une formule (=, +, -, @, tabulation) est neutralisée par une apostrophe.
 */
final class CsvExport
{
    /**
     * @param  list<string>  $headers
     * @param  iterable<array<int, string|int|float|null>>  $rows
     */
    public static function download(string $name, array $headers, iterable $rows): StreamedResponse
    {
        $filename = $name.'-'.now(config('portail.timezone'))->format('Ymd-Hi').'.csv';

        return response()->streamDownload(function () use ($headers, $rows) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\u{FEFF}");
            fputcsv($output, $headers, ';', '"', '');

            foreach ($rows as $row) {
                fputcsv($output, array_map(self::cell(...), $row), ';', '"', '');
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function cell(string|int|float|null $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
