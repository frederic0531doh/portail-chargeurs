<?php

namespace App\Http\Requests\Admin\Concerns;

/** Écritures françaises acceptées dans les formulaires de l'administration, jamais devinées au-delà. */
trait NormalizesAdminInput
{
    /**
     * « 12,5 » devient « 12.5 » ; espaces retirés (« 1 250 »).
     *
     * @param  list<string>  $fields
     */
    protected function normalizeDecimals(array $fields): void
    {
        foreach ($fields as $field) {
            if (is_string($value = $this->input($field))) {
                $value = preg_replace('/\s+/u', '', $value);
                $this->merge([$field => $value === '' ? null : preg_replace('/^(-?\d+),(\d+)$/', '$1.$2', $value)]);
            }
        }
    }

    /**
     * Montant entier : « 25 000 » est accepté ; un champ vide vaut null.
     *
     * @param  list<string>  $fields
     */
    protected function normalizeIntegers(array $fields): void
    {
        foreach ($fields as $field) {
            if (is_string($value = $this->input($field))) {
                $value = preg_replace('/\s+/u', '', $value);
                $this->merge([$field => $value === '' ? null : $value]);
            }
        }
    }

    /** Valeur validée, ou null. */
    protected function stringOrNull(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
