<?php

namespace App\Support\Observatory;

use Generator;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Lecture d'un fichier CSV d'indicateurs avec `fgetcsv`, sans paquet. Encodage : UTF-8 avec ou sans BOM, sinon lu
 * comme Windows-1252 (export Excel) ; séparateur `;` ou `,`, d'après la ligne d'en-tête.
 */
final class IndicatorCsv
{
    public const UTF8 = 'UTF-8';

    public const WINDOWS_1252 = 'Windows-1252';

    public readonly string $encoding;

    public readonly string $delimiter;

    /** @var resource */
    private $stream;

    public function __construct(string $content)
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
            $this->encoding = self::UTF8;
        } elseif (mb_check_encoding($content, 'UTF-8')) {
            $this->encoding = self::UTF8;
        } else {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
            $this->encoding = self::WINDOWS_1252;
        }

        $firstLine = strtok($content, "\r\n") ?: '';
        $this->delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new RuntimeException('Flux temporaire indisponible.');
        }

        fwrite($stream, $content);
        rewind($stream);
        $this->stream = $stream;
    }

    /**
     * Enregistrements du fichier, en-tête compris, avec leur numéro (le premier vaut 1). Les lignes vides sont sautées.
     *
     * @return Generator<int, list<string>>
     */
    public function records(): Generator
    {
        $number = 0;

        while (($record = fgetcsv($this->stream, null, $this->delimiter, '"', '')) !== false) {
            $number++;

            if ($record === [null] || array_filter($record, fn ($cell) => trim((string) $cell) !== '') === []) {
                continue;
            }

            yield $number => array_map(fn ($cell) => Str::trim((string) $cell), $record);
        }

        fclose($this->stream);
    }
}
