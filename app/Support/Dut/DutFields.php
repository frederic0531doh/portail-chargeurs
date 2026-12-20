<?php

namespace App\Support\Dut;

use App\Actions\Account\RegisterShipper;
use App\Enums\BscStatus;
use App\Models\BscRequest;
use App\Models\DutDocument;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Champs saisis par le chargeur : formats et champs exigés à l'émission. Définition unique, commune au web, à l'API et
 * aux actions. `bsc_uuid` désigne le BSC associé ; les autres clés sont des colonnes.
 */
final class DutFields
{
    public const ALL = [
        'carrier_name', 'tractor_plate', 'trailer_plate', 'driver_name', 'driver_phone', 'driver_license',
        'origin', 'destination', 'goods_description', 'weight_kg', 'departure_at', 'bsc_uuid',
    ];

    /** Exigés à l'émission : repères « * » de la maquette. Remorque facultative. À confirmer par l'OIC. */
    public const REQUIRED = ['carrier_name', 'tractor_plate', 'driver_name', 'origin', 'destination', 'goods_description', 'departure_at'];

    private const PLATES = ['tractor_plate', 'trailer_plate'];

    /** Date, avec ou sans heure, avec ou sans fuseau. Années limitées par les colonnes `timestamp`. */
    private const DEPARTURE = '/^(20[0-2]\d|203[0-7])-(\d{2})-(\d{2})(T([01]\d|2[0-3]):[0-5]\d(:[0-5]\d(\.\d{1,6})?)?(Z|[+-](0\d|1[0-4]):[0-5]\d)?)?$/';

    /**
     * Brouillon : tout est facultatif, mais un champ rempli doit être au bon format.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        $plate = ['string', 'max:20', 'regex:/^[A-Z0-9]+(?:[ -]+[A-Z0-9]+)*$/'];

        return array_map(fn (array $rule) => ['sometimes', 'nullable', ...$rule], [
            'carrier_name' => ['string', 'max:255'],
            'tractor_plate' => $plate,
            'trailer_plate' => [...$plate, 'different:tractor_plate'],
            'driver_name' => ['string', 'max:255'],
            'driver_phone' => RegisterShipper::phoneRules(),
            'driver_license' => ['string', 'max:50'],
            'origin' => ['string', 'max:255'],
            'destination' => ['string', 'max:255'],
            'goods_description' => ['string', 'max:2000'],
            'weight_kg' => ['numeric', 'gt:0', 'max:9999999999', 'decimal:0,2'],
            'departure_at' => ['string', function (string $attribute, mixed $value, Closure $fail) {
                if (! is_string($value) || ! preg_match(self::DEPARTURE, $value, $date) || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
                    $fail('validation.date')->translate();
                }
            }],
            'bsc_uuid' => ['uuid'],
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public static function issueRules(): array
    {
        $rules = self::rules();

        foreach (self::REQUIRED as $field) {
            $rules[$field] = ['required', ...array_slice($rules[$field], 2)];
        }

        return $rules;
    }

    /**
     * Met en forme la saisie avant la validation : espaces superflus, immatriculations en majuscules, poids « 38 400,5 ».
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> champs du DUT présents dans la saisie, sans les autres
     */
    public static function normalize(array $input): array
    {
        $data = Arr::only($input, self::ALL);

        foreach ($data as $field => $value) {
            if (is_string($value)) {
                $value = Str::trim($value);
                $data[$field] = match (true) {
                    $value === '' => null,
                    in_array($field, self::PLATES, true) => Str::upper(Str::squish($value)),
                    $field === 'weight_kg' => preg_replace('/^(\d+),(\d{1,2})$/', '$1.$2', preg_replace('/\s+/u', '', $value)),
                    $field === 'bsc_uuid' => Str::lower($value),
                    default => $value,
                };
            }
        }

        return $data;
    }

    /**
     * Colonnes à enregistrer, à partir d'une saisie validée. Un départ sans fuseau est à l'heure de l'OIC.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function attributes(array $data): array
    {
        $attributes = Arr::except($data, 'bsc_uuid');

        if (isset($attributes['departure_at'])) {
            $attributes['departure_at'] = CarbonImmutable::parse($attributes['departure_at'], config('portail.timezone'))->utc();
        }

        return $attributes;
    }

    /** @return array<string, mixed> valeurs enregistrées, au format des règles de validation */
    public static function values(DutDocument $dut): array
    {
        return [
            ...$dut->only(array_diff(self::ALL, ['bsc_uuid'])),
            'departure_at' => $dut->departure_at?->toIso8601String(),
        ];
    }

    /** @return list<string> champs exigés et encore vides */
    public static function missing(DutDocument $dut): array
    {
        return array_values(array_filter(self::REQUIRED, fn (string $field) => blank($dut->getAttribute($field))));
    }

    /**
     * BSC que la structure peut associer à un DUT : envoyés à l'OIC, ni refusés ni annulés (liste de choix et contrôle).
     *
     * @return Builder<BscRequest>
     */
    public static function linkableBsc(Organization $organization): Builder
    {
        return BscRequest::query()->whereBelongsTo($organization)
            ->whereNotIn('status', [BscStatus::Draft, BscStatus::Rejected, BscStatus::Cancelled]);
    }
}
