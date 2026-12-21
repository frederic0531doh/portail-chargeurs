<?php

namespace App\Support\Freight;

use App\Enums\TruckType;
use App\Models\FreightOffer;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Champs d'une offre de fret saisis par le chargeur : formats et champs exigés à la publication. Définition unique,
 * commune au web, à l'API et aux actions.
 */
final class FreightOfferFields
{
    public const ALL = [
        'origin', 'destination', 'goods_type', 'goods_description', 'weight_t', 'truck_type', 'pickup_date', 'closing_at', 'budget_xof',
    ];

    /** Exigés à la publication (formulaire « Publier » de la maquette, plus la marchandise). À confirmer par l'OIC. */
    public const REQUIRED = ['origin', 'destination', 'goods_type', 'weight_t', 'truck_type', 'pickup_date'];

    /** Borne technique d'un montant saisi en XOF (colonnes `unsignedBigInteger`) : pas un tarif. */
    public const MAX_XOF = 999_999_999_999;

    /** Tonnage d'une colonne decimal(10,2). */
    public const MAX_TONNES = 99_999_999;

    /** Date et heure, avec ou sans fuseau ; sans fuseau : heure d'Abidjan. Années limitées par les colonnes `timestamp`. */
    public const DATE_TIME = '/^(20[0-2]\d|203[0-7])-(\d{2})-(\d{2})T([01]\d|2[0-3]):[0-5]\d(:[0-5]\d(\.\d{1,6})?)?(Z|[+-](0\d|1[0-4]):[0-5]\d)?$/';

    /** @return list<mixed> date seule, `AAAA-MM-JJ` */
    public static function dateRules(): array
    {
        return ['date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2038-01-01'];
    }

    /**
     * Brouillon : tout est facultatif, mais un champ rempli doit être au bon format.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return array_map(fn (array $rule) => ['sometimes', 'nullable', ...$rule], [
            'origin' => ['string', 'max:255'],
            'destination' => ['string', 'max:255'],
            'goods_type' => ['string', 'max:100'],
            'goods_description' => ['string', 'max:2000'],
            'weight_t' => ['numeric', 'gt:0', 'max:'.self::MAX_TONNES, 'decimal:0,2'],
            'truck_type' => [Rule::enum(TruckType::class)],
            'pickup_date' => self::dateRules(),
            'closing_at' => ['string', function (string $attribute, mixed $value, Closure $fail) {
                if (! is_string($value) || ! preg_match(self::DATE_TIME, $value, $date) || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
                    $fail('validation.date')->translate();
                }
            }],
            'budget_xof' => ['integer', 'min:1', 'max:'.self::MAX_XOF],
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public static function publishRules(): array
    {
        $rules = self::rules();

        foreach (self::REQUIRED as $field) {
            $rules[$field] = ['required', ...array_slice($rules[$field], 2)];
        }

        return $rules;
    }

    /**
     * Contrôle des dates à la publication : enlèvement pas encore passé, clôture dans le futur et au plus tard à la fin
     * du jour d'enlèvement (heure d'Abidjan).
     *
     * @param  array<string, mixed>  $values  valeurs de FreightOfferFields::values()
     */
    public static function checkDates(Validator $validator, array $values): void
    {
        if ($validator->errors()->hasAny(['pickup_date', 'closing_at']) || ! isset($values['pickup_date'])) {
            return;
        }

        $pickup = CarbonImmutable::parse($values['pickup_date'], config('portail.timezone'));

        if ($pickup->endOfDay()->isPast()) {
            $validator->errors()->add('pickup_date', __('domain.freight_pickup_past'));

            return;
        }

        if (isset($values['closing_at'])) {
            $closing = CarbonImmutable::parse($values['closing_at']);

            if ($closing->isPast() || $closing->greaterThan($pickup->endOfDay())) {
                $validator->errors()->add('closing_at', __('domain.freight_closing_invalid'));
            }
        }
    }

    /** Clôture par défaut : fin du jour d'enlèvement, heure d'Abidjan (règle prudente, à confirmer). */
    public static function defaultClosing(DateTimeInterface $pickupDate): CarbonImmutable
    {
        return CarbonImmutable::parse($pickupDate->format('Y-m-d'), config('portail.timezone'))->endOfDay()->startOfSecond()->utc();
    }

    /**
     * Met en forme la saisie avant la validation : espaces superflus, champ vide = null, tonnage « 28,5 ».
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> champs de l'offre présents dans la saisie, sans les autres
     */
    public static function normalize(array $input): array
    {
        $data = Arr::only($input, self::ALL);

        foreach ($data as $field => $value) {
            if (is_string($value)) {
                $value = Str::trim($value);
                $data[$field] = match (true) {
                    $value === '' => null,
                    $field === 'weight_t' => preg_replace('/^(\d+),(\d{1,2})$/', '$1.$2', preg_replace('/\s+/u', '', $value)),
                    $field === 'budget_xof' => preg_replace('/\s+/u', '', $value),
                    default => $value,
                };
            }
        }

        return $data;
    }

    /**
     * Colonnes à enregistrer, à partir d'une saisie validée. Une clôture sans fuseau est à l'heure de l'OIC.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function attributes(array $data): array
    {
        if (isset($data['closing_at'])) {
            $data['closing_at'] = CarbonImmutable::parse($data['closing_at'], config('portail.timezone'))->utc();
        }

        return $data;
    }

    /** @return array<string, mixed> valeurs enregistrées, au format des règles de validation */
    public static function values(FreightOffer $offer): array
    {
        return [
            ...$offer->only(['origin', 'destination', 'goods_type', 'goods_description', 'weight_t', 'budget_xof']),
            'truck_type' => $offer->truck_type?->value,
            'pickup_date' => $offer->pickup_date?->format('Y-m-d'),
            'closing_at' => $offer->closing_at?->toIso8601String(),
        ];
    }

    /** @return list<string> champs exigés et encore vides */
    public static function missing(FreightOffer $offer): array
    {
        return array_values(array_filter(self::REQUIRED, fn (string $field) => blank($offer->getAttribute($field))));
    }
}
