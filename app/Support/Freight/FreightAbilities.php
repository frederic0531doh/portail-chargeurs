<?php

namespace App\Support\Freight;

use App\Enums\FreightCapacityStatus;
use App\Enums\FreightOfferStatus;
use App\Enums\FreightProposalStatus;
use App\Models\FreightCapacity;
use App\Models\FreightOffer;
use App\Models\FreightProposal;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Boutons proposés au chargeur ou au transporteur : droit donné par la policy et statut. Bloc `actions` de l'API, et
 * écrans du portail. Chaque action refait ces contrôles.
 */
final class FreightAbilities
{
    /**
     * `has_pending_proposal` (withExists, structure active) évite une requête par offre dans une liste.
     *
     * @return array{can_edit: bool, can_publish: bool, can_cancel: bool, can_close: bool, can_propose: bool, can_view_proposals: bool}
     */
    public static function offer(?User $user, FreightOffer $offer): array
    {
        $gate = Gate::forUser($user);

        return [
            'can_edit' => $offer->isEditable() && $gate->allows('update', $offer),
            'can_publish' => $offer->status->canTransitionTo(FreightOfferStatus::Open) && $gate->allows('publish', $offer),
            'can_cancel' => $offer->status->canTransitionTo(FreightOfferStatus::Cancelled) && $gate->allows('cancel', $offer),
            'can_close' => $offer->status->canTransitionTo(FreightOfferStatus::Closed) && $gate->allows('close', $offer),
            'can_propose' => self::canPropose($user, $offer),
            'can_view_proposals' => self::isMember($user, $offer->organization_id),
        ];
    }

    /** Proposer un camion au nom de la structure active : transporteur, autre structure, offre ouverte, rien en attente. */
    public static function canPropose(?User $user, FreightOffer $offer): bool
    {
        $active = $user?->currentOrganization();

        if ($active === null || ! $offer->isReceivingProposals() || $offer->organization_id === $active->getKey()
            || Gate::forUser($user)->denies('offerTransport', $active)) {
            return false;
        }

        $pending = $offer->getAttribute('has_pending_proposal')
            ?? $offer->pendingProposals()->where('organization_id', $active->getKey())->exists();

        return ! $pending;
    }

    /** @return array{can_accept: bool, can_reject: bool, can_withdraw: bool} */
    public static function proposal(?User $user, FreightProposal $proposal): array
    {
        $gate = Gate::forUser($user);
        $pending = $proposal->status === FreightProposalStatus::Pending;
        $deciding = $pending && $proposal->offer->isReceivingProposals();

        return [
            'can_accept' => $deciding && $gate->allows('accept', $proposal),
            'can_reject' => $deciding && $gate->allows('reject', $proposal),
            'can_withdraw' => $pending && $gate->allows('withdraw', $proposal),
        ];
    }

    /** @return array{can_close: bool} */
    public static function capacity(?User $user, FreightCapacity $capacity): array
    {
        return [
            'can_close' => $capacity->status === FreightCapacityStatus::Open && Gate::forUser($user)->allows('close', $capacity),
        ];
    }

    public static function isMember(?User $user, ?int $organizationId): bool
    {
        return $user !== null && $user->isShipper() && $user->organizations->contains('id', $organizationId);
    }
}
