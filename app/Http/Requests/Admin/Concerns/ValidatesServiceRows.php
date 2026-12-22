<?php

namespace App\Http\Requests\Admin\Concerns;

/** Lignes d'une fiche service (étapes, pièces) envoyées comme liste complète : `<clé>.N.<champ>`, plus `uuid` caché. */
trait ValidatesServiceRows
{
    /**
     * Une liste absente (toutes les lignes retirées) vaut une liste vide.
     *
     * @param  array<string, array<int, mixed>>  $itemRules
     * @return array<string, array<int, mixed>>
     */
    protected function rowRules(string $key, array $itemRules): array
    {
        $rules = [
            $key => ['sometimes', 'array', 'list', 'max:50'],
            $key.'.*' => ['array'],
            $key.'.*.uuid' => ['nullable', 'string', 'uuid'],
        ];

        foreach ($itemRules as $field => $fieldRules) {
            $rules[$key.'.*.'.$field] = $fieldRules;
        }

        return $rules;
    }

    /**
     * @param  array<string, string>  $labels  champ => libellé
     * @return array<string, string>
     */
    protected function rowAttributes(string $key, array $labels): array
    {
        return collect($labels)->mapWithKeys(fn (string $label, string $field) => [$key.'.*.'.$field => $label])
            ->put($key, 'liste')->all();
    }

    /** @return list<array<string, mixed>> lignes validées, dans l'ordre reçu */
    public function rows(string $key): array
    {
        return array_values($this->validated($key) ?? []);
    }

    /** Espaces de début et de fin retirés ; un texte vide devient inconnu. */
    protected function trimRows(string $key): void
    {
        $rows = $this->input($key);

        if (! is_array($rows)) {
            return;
        }

        $this->merge([$key => array_map(fn (mixed $row) => is_array($row)
            ? array_map(fn (mixed $value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value, $row)
            : $row, $rows)]);
    }
}
