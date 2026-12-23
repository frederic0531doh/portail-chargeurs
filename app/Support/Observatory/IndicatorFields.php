<?php

namespace App\Support\Observatory;

use App\Enums\TransportMode;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Champs d'un indicateur, communs à la saisie (SaveIndicator) et à l'import CSV (PreviewIndicatorImport). */
final class IndicatorFields
{
    public const FIELDS = ['mode', 'key', 'label_fr', 'label_en', 'unit', 'period', 'value', 'source'];

    public const REQUIRED = ['mode', 'key', 'label_fr', 'period', 'value'];

    /** Autres écritures admises pour `mode` (libellés français). */
    private const MODE_ALIASES = ['portuaire' => 'port', 'routier' => 'road', 'route' => 'road', 'mer' => 'maritime'];

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'mode' => ['required', Rule::enum(TransportMode::class)],
            'key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9_.-]*$/'],
            'label_fr' => ['required', 'string', 'max:255'],
            'label_en' => ['nullable', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:30'],
            'period' => ['required', 'string', 'regex:/^(19|20)\d{2}-(0[1-9]|1[0-2])$/'],
            'value' => ['required', 'string', 'regex:/^-?\d{1,14}(\.\d{1,4})?$/'],
            'source' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> messages propres aux formats */
    public static function messages(): array
    {
        return [
            'key.regex' => __('domain.indicator_key'),
            'period.regex' => __('domain.indicator_period'),
            'value.regex' => __('domain.indicator_value'),
        ];
    }

    /**
     * Met en forme la saisie : espaces superflus, champ vide = null, mode en minuscules (ou libellé français), clé en
     * minuscules, valeur « 1 234,5 » ou « 1234.5 » écrite avec un point.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        $data = [];

        foreach (Arr::only($input, self::FIELDS) as $field => $value) {
            $value = is_string($value) ? (Str::squish($value) === '' ? null : Str::squish($value)) : $value;
            $data[$field] = match ($field) {
                'mode' => is_string($value) ? (self::MODE_ALIASES[Str::lower($value)] ?? Str::lower($value)) : $value,
                'key' => is_string($value) ? Str::lower($value) : $value,
                'value' => self::number($value),
                default => $value,
            };
        }

        return $data;
    }

    /** Nombre saisi en texte : espaces de milliers retirés, virgule décimale acceptée. Une forme ambiguë reste telle quelle. */
    private static function number(mixed $value): mixed
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (! is_string($value)) {
            return $value;
        }

        $number = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $value);

        if (str_contains($number, ',') && ! str_contains($number, '.') && substr_count($number, ',') === 1) {
            $number = str_replace(',', '.', $number);
        }

        return $number;
    }
}
