<?php

namespace App\Support\Bsc;

use App\Enums\Packaging;
use App\Models\BscRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Champs saisis par le chargeur : étapes du formulaire, formats, champs exigés à la soumission. Définition unique,
 * commune au web, à l'API et aux actions.
 */
final class BscFields
{
    /** Étapes 1 et 2 de la maquette (App-Documents.dc.html). Les étapes 3 à 5 n'ont pas de champ. */
    public const STEPS = [
        1 => ['vessel_name', 'voyage_number', 'bill_of_lading', 'port_of_loading', 'port_of_discharge', 'eta', 'shipper_name', 'consignee_name'],
        2 => ['goods_description', 'hs_code', 'packaging', 'containers_count', 'container_numbers', 'gross_weight_kg', 'fob_value', 'currency'],
    ];

    /** Exigés à la soumission : récapitulatif de l'étape 1 et repères « * » de l'étape 2. À confirmer par l'OIC. */
    public const REQUIRED = [
        'vessel_name', 'bill_of_lading', 'port_of_loading', 'port_of_discharge', 'eta',
        'goods_description', 'hs_code', 'packaging', 'gross_weight_kg', 'fob_value', 'currency',
    ];

    private const CODES = ['port_of_loading', 'port_of_discharge', 'currency'];

    private const NUMBERS = ['containers_count', 'gross_weight_kg', 'fob_value'];

    /** @return list<string> */
    public static function all(): array
    {
        return array_merge(...array_values(self::STEPS));
    }

    /**
     * Brouillon : tout est facultatif, mais un champ rempli doit être au bon format.
     *
     * @param  int|null  $step  limite aux champs de cette étape
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?int $step = null): array
    {
        $rules = [
            'vessel_name' => ['string', 'max:255'],
            'voyage_number' => ['string', 'max:50'],
            'bill_of_lading' => ['string', 'max:100'],
            'port_of_loading' => ['string', 'regex:/^[A-Z]{2}[A-Z2-9]{3}$/'], // UN/LOCODE
            'port_of_discharge' => ['string', 'regex:/^[A-Z]{2}[A-Z2-9]{3}$/', 'different:port_of_loading'],
            'eta' => ['date_format:Y-m-d'],
            'shipper_name' => ['string', 'max:255'],
            'consignee_name' => ['string', 'max:255'],
            'goods_description' => ['string', 'max:2000'],
            'hs_code' => ['string', 'regex:/^\d{4}(\.?\d{2}){1,4}$/'],
            'packaging' => [Rule::enum(Packaging::class)],
            'containers_count' => ['integer', 'min:1', 'max:9999'],
            'container_numbers' => ['array', 'list', 'max:500'],
            'gross_weight_kg' => ['numeric', 'gt:0', 'max:9999999999', 'decimal:0,2'],
            'fob_value' => ['numeric', 'gt:0', 'max:9999999999999', 'decimal:0,2'],
            'currency' => [Rule::in(config('portail.bsc.currencies'))],
        ];

        $rules = array_map(fn (array $rule) => ['sometimes', 'nullable', ...$rule], $rules);
        $rules['container_numbers.*'] = ['required', 'string', 'distinct', 'regex:/^[A-Z]{3}[UJZ] ?\d{6}-?\d$/']; // ISO 6346

        return $step === null ? $rules : Arr::only($rules, [...self::STEPS[$step] ?? [], ...($step === 2 ? ['container_numbers.*'] : [])]);
    }

    /** @return array<string, array<int, mixed>> */
    public static function submissionRules(): array
    {
        $rules = self::rules();

        foreach (self::REQUIRED as $field) {
            $rules[$field] = ['required', ...array_values(array_diff_key($rules[$field], [0, 1]))];
        }

        return $rules;
    }

    /**
     * Met en forme la saisie avant la validation : codes en majuscules, espaces des nombres retirés (« 38 400 »),
     * virgule décimale, numéros de conteneurs saisis un par ligne.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> champs du BSC présents dans la saisie, sans les autres
     */
    public static function normalize(array $input): array
    {
        $data = Arr::only($input, self::all());

        foreach ($data as $field => $value) {
            if (is_string($value)) {
                $value = Str::trim($value);
                $data[$field] = match (true) {
                    $value === '' => null,
                    in_array($field, self::CODES, true) => Str::upper($value),
                    in_array($field, self::NUMBERS, true) => preg_replace('/^(\d+),(\d{1,2})$/', '$1.$2', preg_replace('/\s+/u', '', $value)),
                    $field === 'container_numbers' => preg_split('/\R/u', $value),
                    default => $value,
                };
            }
        }

        if (is_array($data['container_numbers'] ?? null)) {
            $data['container_numbers'] = array_values(array_filter(array_map(
                fn ($number) => is_string($number) ? Str::upper(Str::squish($number)) : $number,
                $data['container_numbers'],
            ), filled(...))) ?: null;
        }

        return $data;
    }

    /** @return array<string, mixed> valeurs enregistrées, au format des règles de validation */
    public static function values(BscRequest $bsc): array
    {
        return [
            ...$bsc->only(self::all()),
            'eta' => $bsc->eta?->format('Y-m-d'),
            'packaging' => $bsc->packaging?->value,
        ];
    }

    /**
     * Valeurs à reprendre dans une nouvelle demande. Une arrivée prévue passée et toute valeur que les règles actuelles
     * refusent sont laissées de côté : le chargeur les ressaisit.
     *
     * @return array<string, mixed>
     */
    public static function reusable(BscRequest $bsc): array
    {
        $values = self::normalize(self::values($bsc));

        if ($values['eta'] !== null && $values['eta'] < now(config('portail.timezone'))->format('Y-m-d')) {
            unset($values['eta']);
        }

        $invalid = array_map(
            fn (string $key) => Str::before($key, '.'), // container_numbers.3
            Validator::make($values, self::rules())->errors()->keys(),
        );

        return Arr::except($values, $invalid);
    }

    /** @return list<string> champs exigés et encore vides */
    public static function missing(BscRequest $bsc): array
    {
        $values = self::values($bsc);

        return array_values(array_filter(self::REQUIRED, fn (string $field) => blank($values[$field])));
    }
}
