<?php

namespace App\Support\Admin;

use App\Enums\FreightOfferStatus;
use App\Models\FreightCapacity;
use App\Models\FreightOffer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Offres et camions de la Bourse de Fret consultés par l'OIC. Les structures publient elles-mêmes : l'OIC n'intervient
 * que pour retirer une publication, avec un motif (App\Actions\Freight\ModerateFreightOffer, ModerateFreightCapacity).
 */
final class FreightRegister
{
    /** Termes de recherche plus longs ignorés au-delà. */
    public const SEARCH_LENGTH = 60;

    /**
     * Offres publiées. Un brouillon n'est jamais montré, même annulé par le chargeur avant sa publication.
     *
     * @return Builder<FreightOffer>
     */
    public static function offers(): Builder
    {
        return FreightOffer::query()->whereNot('freight_offers.status', FreightOfferStatus::Draft)
            ->where(fn (Builder $query) => $query->whereNot('freight_offers.status', FreightOfferStatus::Cancelled)
                ->orWhereNotNull('freight_offers.published_at'));
    }

    /**
     * Recherche du domaine (référence, trajet, marchandise), et raison sociale de la structure.
     *
     * @param  Builder<FreightOffer>  $query
     * @return Builder<FreightOffer>
     */
    public static function searchOffers(Builder $query, string $term): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereHas('organization', fn (Builder $query) => self::like($query, 'organizations.legal_name', $term))
            // La recherche du domaine retire ces caractères : un terme vide y correspondrait à tout.
            ->when(trim($term, ' \\%_') !== '', fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query->search($term))));
    }

    /**
     * Origine, destination ou raison sociale du transporteur.
     *
     * @param  Builder<FreightCapacity>  $query
     * @return Builder<FreightCapacity>
     */
    public static function searchCapacities(Builder $query, string $term): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => self::like($query, 'freight_capacities.origin', $term))
            ->orWhere(fn (Builder $query) => self::like($query, 'freight_capacities.destination', $term))
            ->orWhereHas('organization', fn (Builder $query) => self::like($query, 'organizations.legal_name', $term)));
    }

    /**
     * Publiées entre ces deux jours compris, à l'heure de l'OIC. Une offre d'avant la colonne `published_at` compte à sa
     * date de création.
     *
     * @param  Builder<FreightOffer>  $query
     * @param  string  $from  AAAA-MM-JJ ; une date vide ou illisible ne filtre pas
     * @return Builder<FreightOffer>
     */
    public static function publishedBetween(Builder $query, string $from, string $to): Builder
    {
        $column = 'coalesce(freight_offers.published_at, freight_offers.created_at)';

        return $query
            ->when(self::day($from), fn (Builder $query, CarbonImmutable $day) => $query->whereRaw("$column >= ?", [$day->utc()->toDateTimeString()]))
            ->when(self::day($to), fn (Builder $query, CarbonImmutable $day) => $query->whereRaw("$column < ?", [$day->addDay()->utc()->toDateTimeString()]));
    }

    /**
     * Camions publiés entre ces deux jours compris, à l'heure de l'OIC.
     *
     * @param  Builder<FreightCapacity>  $query
     * @return Builder<FreightCapacity>
     */
    public static function capacitiesPublishedBetween(Builder $query, string $from, string $to): Builder
    {
        return $query
            ->when(self::day($from), fn (Builder $query, CarbonImmutable $day) => $query->where('freight_capacities.created_at', '>=', $day->utc()))
            ->when(self::day($to), fn (Builder $query, CarbonImmutable $day) => $query->where('freight_capacities.created_at', '<', $day->addDay()->utc()));
    }

    /** Offre retirée de la place de marché par l'OIC (le motif n'est écrit que par la modération). */
    public static function isModerated(FreightOffer|FreightCapacity $listing): bool
    {
        return $listing->cancellation_reason !== null;
    }

    /** Jour lisible au format AAAA-MM-JJ, à minuit à l'heure de l'OIC. */
    public static function day(string $value): ?CarbonImmutable
    {
        return preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/', $value, $date) && checkdate((int) $date[2], (int) $date[3], (int) $date[1])
            ? CarbonImmutable::parse($value, config('portail.timezone'))
            : null;
    }

    /** Tonnage lisible : « 28 t », « 12,5 t ». */
    public static function tonnes(float|string|null $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (float) $value;

        return number_format($value, fmod($value, 1) == 0 ? 0 : 2, ',', "\u{202F}")."\u{00A0}t";
    }

    /** Tonnage d'un export, sans unité ni zéro inutile : « 28 », « 12,5 ». */
    public static function number(float|string|null $value): string
    {
        return $value === null ? '' : str_replace('.', ',', (string) (float) $value);
    }

    /** @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query */
    private static function like(Builder $query, string $column, string $term): void
    {
        $query->whereRaw("$column like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%']);
    }
}
