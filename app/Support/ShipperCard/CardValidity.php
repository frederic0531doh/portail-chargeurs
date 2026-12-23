<?php

namespace App\Support\ShipperCard;

use App\Enums\ShipperCardStatus;
use App\Models\Setting;
use App\Models\ShipperCard;
use Carbon\CarbonImmutable;

/**
 * Tarif, durée de validité et échéance d'une carte du chargeur. Tarif et durée sont [à fournir] par l'OIC
 * (`settings.shipper_card`) : tant qu'ils manquent, rien n'est payé en ligne et l'échéance est saisie par l'agent.
 */
final class CardValidity
{
    /** Borne technique d'une échéance saisie : pas une durée de validité. */
    private const MAX_YEARS = 10;

    /** Tarif en francs CFA entiers, ou null : rien à payer en ligne. */
    public static function fee(): ?int
    {
        return self::positive(Setting::get('shipper_card.fee_xof'));
    }

    /** Durée de validité en mois, ou null : échéance saisie à chaque émission et renouvellement. */
    public static function months(): ?int
    {
        return self::positive(Setting::get('shipper_card.validity_months'));
    }

    /** Premier jour d'échéance admis : après aujourd'hui, et après l'échéance en cours pour un renouvellement. */
    public static function earliest(ShipperCard $card): CarbonImmutable
    {
        $today = CarbonImmutable::now(config('portail.timezone'))->startOfDay();
        $current = $card->expires_at?->toImmutable()->tz(config('portail.timezone'))->startOfDay();

        return ($current !== null && $current->gt($today) ? $current : $today)->addDay();
    }

    /** Échéance proposée (fin du jour), si la durée est connue : échéance en cours, ou aujourd'hui, plus la durée. */
    public static function proposed(ShipperCard $card): ?CarbonImmutable
    {
        $months = self::months();

        return $months === null ? null : ShipperCard::endOfDay(self::earliest($card)->subDay()->addMonthsNoOverflow($months));
    }

    /**
     * Champ `expires_on` (AAAA-MM-JJ, heure d'Abidjan) de l'émission et du renouvellement.
     *
     * @return list<string>
     */
    public static function expiryRules(ShipperCard $card): array
    {
        $earliest = self::earliest($card);

        return [
            self::months() === null ? 'required' : 'nullable',
            'date_format:Y-m-d',
            'after_or_equal:'.$earliest->format('Y-m-d'),
            'before_or_equal:'.$earliest->addYears(self::MAX_YEARS)->format('Y-m-d'),
        ];
    }

    /** Statut que l'échéance donne à une carte en cours de validité : `active`, `expiring` (60 jours) ou `expired`. */
    public static function statusFor(ShipperCard $card): ShipperCardStatus
    {
        return match (true) {
            $card->expires_at === null || $card->expires_at->isPast() => ShipperCardStatus::Expired,
            $card->daysLeft() <= (int) config('portail.shipper_cards.expiring_days') => ShipperCardStatus::Expiring,
            default => ShipperCardStatus::Active,
        };
    }

    private static function positive(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
