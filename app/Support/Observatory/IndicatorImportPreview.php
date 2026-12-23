<?php

namespace App\Support\Observatory;

/**
 * Aperçu d'un import CSV d'indicateurs (PreviewIndicatorImport), gardé en cache sous `token` pour l'agent qui l'a
 * demandé, puis enregistré par ApplyIndicatorImport. Seules les lignes de `rows` sont enregistrables.
 */
final class IndicatorImportPreview
{
    /**
     * @param  list<array{line: int, mode: string, key: string, label_fr: string, label_en: ?string, unit: ?string, period: string, value: string, source: ?string, previous: ?string}>  $rows
     *                                                                                                                                                                                          lignes valides ; `previous` : valeur existante remplacée, ou null
     * @param  array<int, list<string>>  $errors  numéro de ligne du fichier (en-tête = 1) => messages
     * @param  list<string>  $fileErrors  erreurs du fichier entier (en-tête, taille, nombre de lignes) : rien n'est enregistrable
     */
    public function __construct(
        public readonly string $token,
        public readonly array $rows,
        public readonly array $errors,
        public readonly array $fileErrors,
        public readonly ?string $encoding,
        public readonly ?string $delimiter,
    ) {}

    /** Lignes qui remplaceraient une valeur existante (même `mode`, `key` et `period`). */
    public function replacements(): array
    {
        return array_values(array_filter($this->rows, fn (array $row) => $row['previous'] !== null));
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [] || $this->fileErrors !== [];
    }

    public function canBeApplied(): bool
    {
        return $this->fileErrors === [] && $this->rows !== [];
    }

    /** @return array{token: string, rows: int, created: int, replaced: int, errors: int, encoding: ?string, delimiter: ?string} */
    public function summary(): array
    {
        $replaced = count($this->replacements());

        return [
            'token' => $this->token,
            'rows' => count($this->rows),
            'created' => count($this->rows) - $replaced,
            'replaced' => $replaced,
            'errors' => count($this->errors),
            'encoding' => $this->encoding,
            'delimiter' => $this->delimiter,
        ];
    }
}
