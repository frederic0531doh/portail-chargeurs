<?php

namespace App\Support\Admin;

use App\Enums\ShipperCardStatus;
use App\Models\ShipperCard;
use Illuminate\Database\Eloquent\Builder;

/**
 * Onglets de la file des cartes du chargeur (?statut=). Les deux premiers attendent une décision de l'OIC ; un
 * renouvellement demandé figure aussi dans l'onglet de son statut (« Expirent sous 60 jours », « Actives »…).
 */
enum CardQueue: string
{
    case Requests = 'demandes';
    case Renewals = 'renouvellements';
    case Expiring = 'expirent';
    case Active = 'actives';
    case Expired = 'expirees';
    case Suspended = 'suspendues';
    case Refused = 'refusees';

    /** Statuts d'une carte émise dont le renouvellement peut être conclu (RequestShipperCardRenewal::FROM). */
    private const RENEWABLE = [ShipperCardStatus::Active, ShipperCardStatus::Expiring, ShipperCardStatus::Expired];

    public function label(): string
    {
        return match ($this) {
            self::Requests => 'Demandes à traiter',
            self::Renewals => 'Renouvellements demandés',
            self::Expiring => 'Expirent sous '.(int) config('portail.shipper_cards.expiring_days').' jours',
            self::Active => 'Actives',
            self::Expired => 'Expirées',
            self::Suspended => 'Suspendues',
            self::Refused => 'Refusées',
        };
    }

    /** @param  Builder<ShipperCard>  $query */
    public function filter(Builder $query): void
    {
        match ($this) {
            self::Requests => $query->where('status', ShipperCardStatus::Pending),
            self::Renewals => self::renewals($query),
            self::Expiring => $query->where('status', ShipperCardStatus::Expiring),
            self::Active => $query->where('status', ShipperCardStatus::Active),
            self::Expired => $query->where('status', ShipperCardStatus::Expired),
            self::Suspended => $query->where('status', ShipperCardStatus::Suspended),
            self::Refused => $query->where('status', ShipperCardStatus::Refused),
        };
    }

    /** @return array{0: string, 1: string} tri par défaut : colonne et sens */
    public function defaultSort(): array
    {
        return match ($this) {
            self::Requests, self::Renewals => ['requested_at', 'asc'],
            self::Expiring, self::Active => ['expires_at', 'asc'],
            self::Expired => ['expires_at', 'desc'],
            self::Suspended, self::Refused => ['updated_at', 'desc'],
        };
    }

    /** La file attend-elle une décision de l'OIC (ancienneté de la demande affichée) ? */
    public function isToProcess(): bool
    {
        return in_array($this, [self::Requests, self::Renewals], true);
    }

    /** Onglet ouvert par défaut : les demandes, sinon les renouvellements s'il n'y a qu'eux. */
    public static function default(array $counts): self
    {
        return ($counts[self::Requests->value] ?? 0) === 0 && ($counts[self::Renewals->value] ?? 0) > 0 ? self::Renewals : self::Requests;
    }

    /**
     * Cartes qui attendent une décision de l'OIC : premières demandes et renouvellements demandés.
     *
     * @return Builder<ShipperCard>
     */
    public static function toProcess(): Builder
    {
        return ShipperCard::query()->whereNotNull('requested_at')
            ->whereIn('status', [ShipperCardStatus::Pending, ...self::RENEWABLE]);
    }

    /** Demande suivante de la file (la plus ancienne après celle-ci, sinon la plus ancienne), ou null. */
    public static function after(ShipperCard $card): ?ShipperCard
    {
        $others = fn () => self::toProcess()->whereKeyNot($card->getKey())->orderBy('requested_at')->orderBy('id');

        return ($card->requested_at ? $others()->where('requested_at', '>=', $card->requested_at)->first() : null) ?? $others()->first();
    }

    /** @return array<string, int> valeur => nombre de cartes */
    public static function counts(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $tab) => [
            $tab->value => tap(ShipperCard::query(), fn (Builder $query) => $tab->filter($query))->count(),
        ])->all();
    }

    /** @param  Builder<ShipperCard>  $query */
    private static function renewals(Builder $query): void
    {
        $query->whereNotNull('requested_at')->whereIn('status', self::RENEWABLE);
    }
}
