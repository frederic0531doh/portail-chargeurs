<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\FreightOfferStatus;
use App\Enums\FreightProposalStatus;
use App\Enums\VerificationStatus;
use App\Models\FreightCapacity;
use App\Models\FreightOffer;
use App\Models\FreightProposal;
use App\Models\Organization;
use App\Models\User;
use App\Support\DisplayDate;
use App\Support\Freight\FreightAbilities;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Textes et données des écrans de la Bourse de Fret (App-BourseFret.dc.html). Lecture seule : droits, statuts et
 * contrôles viennent du domaine (App\Support\Freight, App\Actions\Freight).
 */
class FreightScreen
{
    /** Tracé d'une offre (trajet). */
    public const BOX = 'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10';

    /** Tracé d'un camion. */
    public const TRUCK = 'M2 7h12v9H2zM14 10h4l3 3v3h-7M5 18.5a1.5 1.5 0 1 0 3 0a1.5 1.5 0 1 0-3 0M16 18.5a1.5 1.5 0 1 0 3 0a1.5 1.5 0 1 0-3 0';

    /** Une offre publiée depuis moins longtemps est « Nouveau ». */
    private const NEW_HOURS = 24;

    /**
     * Nombre de propositions (hors retraits) et proposition en attente de la structure active : une requête pour toute
     * la liste (comme Api\V1\FreightOfferController).
     *
     * @template TQuery of Builder|Relation
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function withListData(Builder|Relation $query, ?Organization $active): Builder|Relation
    {
        return $query->with('organization')
            ->withCount(['proposals' => fn (Builder $proposals) => $proposals->where('status', '!=', FreightProposalStatus::Withdrawn)])
            ->withExists(['proposals as has_pending_proposal' => fn (Builder $proposals) => $proposals
                ->where('status', FreightProposalStatus::Pending)->where('organization_id', $active?->getKey())]);
    }

    public static function route(FreightOffer|FreightCapacity $listing): string
    {
        return implode(' → ', self::ends($listing));
    }

    /** @return array{string, string} origine et destination, ou « À préciser » (brouillon), « Toutes destinations » (camions) */
    public static function ends(FreightOffer|FreightCapacity $listing): array
    {
        $destination = $listing->destination ?? ($listing instanceof FreightCapacity ? __('portail.freight.any_destination') : null);

        return [$listing->origin ?? __('portail.freight.to_define'), $destination ?? __('portail.freight.to_define')];
    }

    public static function tonnes(int|float|string|null $weight): ?string
    {
        return $weight === null ? null : Figure::format($weight)."\u{00A0}t";
    }

    /** « 21 déc. » ou « Dec 21 », heure d'Abidjan. */
    public static function day(?CarbonInterface $date): ?string
    {
        return $date === null ? null : DisplayDate::format($date, app()->isLocale('fr') ? 'D MMM' : 'MMM D');
    }

    /**
     * Ligne d'une offre : place de marché ou publications de la structure.
     *
     * @return array{from: string, to: string, who: string, chips: list<string>, label: string, color: string, cta: string, url: string, icon: string}
     */
    public function offerRow(User $user, FreightOffer $offer, bool $mine = false): array
    {
        [$from, $to] = self::ends($offer);
        [$label, $color] = $mine ? $this->ownBadge($offer) : $this->marketBadge($user, $offer);
        $isMember = FreightAbilities::isMember($user, $offer->organization_id);

        return [
            'from' => $from,
            'to' => $to,
            'who' => $isMember
                ? __($offer->status === FreightOfferStatus::Draft ? 'portail.freight.who.draft' : 'portail.freight.who.offer', ['reference' => $offer->reference])
                : implode(' · ', array_filter([__('portail.freight.who.shipper'), $this->publishedAgo($offer)])),
            'chips' => $this->offerChips($offer),
            'label' => $label,
            'color' => $color,
            'cta' => $this->offerCta($user, $offer, $isMember),
            'url' => $offer->status === FreightOfferStatus::Draft && $isMember
                ? route('app.freight.offers.edit', $offer)
                : route('app.freight.offers.show', $offer),
            'icon' => self::BOX,
        ];
    }

    /**
     * Ligne de camions disponibles.
     *
     * @return array{from: string, to: string, who: string, chips: list<string>, label: string, color: string, icon: string}
     */
    public function capacityRow(User $user, FreightCapacity $capacity): array
    {
        [$from, $to] = self::ends($capacity);
        $isMember = FreightAbilities::isMember($user, $capacity->organization_id);

        return [
            'from' => $from,
            'to' => $to,
            'who' => $isMember ? __('portail.freight.who.yours') : implode(' · ', array_filter([
                __('portail.freight.who.carrier'),
                $capacity->trucks_count > 1 ? trans_choice('portail.freight.who.trucks', $capacity->trucks_count) : null,
            ])),
            'chips' => array_values(array_filter([
                $capacity->truck_type?->label(),
                $capacity->trucks_count > 1
                    ? __('portail.freight.chips.trucks', ['count' => $capacity->trucks_count, 'capacity' => self::tonnes($capacity->capacity_t)])
                    : self::tonnes($capacity->capacity_t),
                $capacity->available_to && ! $capacity->available_to->isSameDay($capacity->available_from)
                    ? __('portail.freight.chips.available_until', ['from' => self::day($capacity->available_from), 'to' => self::day($capacity->available_to)])
                    : __('portail.freight.chips.available', ['date' => self::day($capacity->available_from)]),
            ])),
            'label' => $capacity->status->label(),
            'color' => $capacity->status->color(),
            'icon' => self::TRUCK,
        ];
    }

    /**
     * Ligne d'une proposition de la structure active, sur l'offre d'un chargeur.
     *
     * @return array{from: string, to: string, who: string, chips: list<string>, label: string, color: string, url: string, icon: string}
     */
    public function proposalRow(FreightProposal $proposal): array
    {
        $offer = $proposal->offer;
        [$from, $to] = self::ends($offer);

        return [
            'from' => $from,
            'to' => $to,
            'who' => __('portail.freight.who.proposal', ['reference' => $offer->reference]),
            'chips' => array_values(array_filter([
                Money::xof($proposal->price_xof),
                trans_choice('portail.freight.who.trucks', $proposal->trucks_count),
                $offer->pickup_date ? __('portail.freight.chips.pickup', ['date' => self::day($offer->pickup_date)]) : null,
            ])),
            'label' => $proposal->status->label(),
            'color' => $proposal->status->color(),
            'url' => route('app.freight.offers.show', $offer),
            'icon' => self::TRUCK,
        ];
    }

    /** @return list<string> marchandise, tonnage, date d'enlèvement */
    public function offerChips(FreightOffer $offer): array
    {
        return array_values(array_filter([
            $offer->goods_type,
            self::tonnes($offer->weight_t),
            $offer->pickup_date ? __('portail.freight.chips.pickup', ['date' => self::day($offer->pickup_date)]) : null,
        ]));
    }

    /**
     * Pourquoi la personne ne peut pas proposer de camion sur cette offre, ou null si elle le peut.
     */
    public function proposeBlocker(User $user, FreightOffer $offer): ?string
    {
        $active = $user->currentOrganization();

        return match (true) {
            FreightAbilities::canPropose($user, $offer) => null,
            $active !== null && $offer->organization_id === $active->getKey() => __('portail.freight.cannot_propose.own'),
            ! $offer->isReceivingProposals() => __('portail.freight.cannot_propose.closed'),
            $active === null || $user->cannot('offerTransport', $active) => __('portail.freight.cannot_propose.carrier'),
            default => __('portail.freight.cannot_propose.pending'),
        };
    }

    /**
     * Pourquoi la publication est fermée à cette personne (OrganizationPolicy::submit), ou null.
     */
    public function publishNotice(User $user, Organization $organization): ?string
    {
        if ($user->can('submit', $organization)) {
            return null;
        }

        return __('portail.freight.notices.'.match ($organization->verification_status) {
            VerificationStatus::Suspended => 'suspended',
            VerificationStatus::Rejected => 'rejected',
            VerificationStatus::Verified => 'role',
            default => 'pending',
        });
    }

    /**
     * Choix des filtres : valeurs présentes sur la place de marché.
     *
     * @param  Builder<FreightOffer>|Builder<FreightCapacity>  $query
     * @return array<string, string>
     */
    public static function choices(Builder $query, string $column): array
    {
        $values = (clone $query)->whereNotNull($column)->distinct()->orderBy($column)->limit(50)->pluck($column)->all();

        return ['' => __('portail.freight.filters.all'), ...array_combine($values, $values)];
    }

    /** @return array{string, string} libellé et couleur de la pastille, sur la place de marché */
    private function marketBadge(User $user, FreightOffer $offer): array
    {
        $count = (int) $offer->proposals_count;

        return match (true) {
            FreightAbilities::isMember($user, $offer->organization_id) => [__('portail.freight.badges.mine'), 'info'],
            (bool) $offer->getAttribute('has_pending_proposal') => [__('portail.freight.badges.sent'), 'ok'],
            $offer->closing_at !== null && $offer->closing_at->copy()->setTimezone(config('portail.timezone'))->isToday() => [__('portail.freight.badges.closing_today'), 'wait'],
            $count > 0 => [trans_choice('portail.freight.badges.proposals', $count), 'info'],
            $offer->published_at !== null && $offer->published_at->gt(now()->subHours(self::NEW_HOURS)) => [__('portail.freight.badges.new'), 'ok'],
            default => [trans_choice('portail.freight.badges.proposals', 0), 'draft'],
        };
    }

    /** @return array{string, string} offre ouverte : propositions en attente ; sinon le statut */
    private function ownBadge(FreightOffer $offer): array
    {
        if ($offer->isReceivingProposals()) {
            $count = (int) $offer->proposals_count;

            return [trans_choice('portail.freight.badges.proposals', $count), $count > 0 ? 'info' : 'draft'];
        }

        return [$offer->status->label(), $offer->status->color()];
    }

    private function offerCta(User $user, FreightOffer $offer, bool $isMember): string
    {
        return match (true) {
            $isMember && $offer->status === FreightOfferStatus::Draft => __('portail.freight.cta.complete'),
            $isMember && $offer->isReceivingProposals() && $offer->proposals_count > 0 => __('portail.freight.cta.compare'),
            ! $isMember && FreightAbilities::canPropose($user, $offer) => __('portail.freight.cta.propose'),
            default => __('portail.freight.cta.view'),
        };
    }

    private function publishedAgo(FreightOffer $offer): ?string
    {
        return $offer->published_at === null ? null : __('portail.freight.who.published', [
            'ago' => $offer->published_at->copy()->locale(app()->getLocale())->diffForHumans(['parts' => 1, 'options' => CarbonInterface::ONE_DAY_WORDS]),
        ]);
    }
}
