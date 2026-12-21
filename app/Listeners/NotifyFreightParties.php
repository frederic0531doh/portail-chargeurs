<?php

namespace App\Listeners;

use App\Enums\FreightCapacityStatus;
use App\Enums\FreightOfferStatus;
use App\Enums\FreightProposalStatus;
use App\Events\FreightCapacityStatusChanged;
use App\Events\FreightOfferStatusChanged;
use App\Events\FreightProposalStatusChanged;
use App\Models\Organization;
use App\Notifications\Freight\FreightUpdated;
use Illuminate\Support\Facades\Notification;

/**
 * Membres actifs de la structure concernée : nouvelle proposition (structure de l'offre), proposition acceptée ou
 * refusée (transporteur), offre expirée ou retirée par l'OIC, camions retirés par l'OIC. Rien pour ce que la structure
 * a fait elle-même (retrait d'une proposition, annulation, clôture).
 */
class NotifyFreightParties
{
    public function handleProposal(FreightProposalStatusChanged $event): void
    {
        $proposal = $event->proposal;
        $offer = $proposal->offer()->withTrashed()->firstOrFail();

        [$kind, $organizationId] = match (true) {
            $event->from === null => ['proposal_received', $offer->organization_id],
            $event->status === FreightProposalStatus::Accepted => ['proposal_accepted', $proposal->organization_id],
            $event->status === FreightProposalStatus::Rejected => ['proposal_rejected', $proposal->organization_id],
            default => [null, null],
        };

        if ($kind !== null) {
            $this->notify($organizationId, new FreightUpdated($kind, $offer->uuid, $offer->reference));
        }
    }

    public function handleOffer(FreightOfferStatusChanged $event): void
    {
        $kind = match (true) {
            $event->status === FreightOfferStatus::Expired => 'offer_expired',
            $event->status === FreightOfferStatus::Cancelled && $event->reason !== null => 'offer_moderated',
            default => null,
        };

        if ($kind !== null) {
            $this->notify($event->offer->organization_id, new FreightUpdated($kind, $event->offer->uuid, $event->offer->reference, $event->reason));
        }
    }

    public function handleCapacity(FreightCapacityStatusChanged $event): void
    {
        if ($event->status === FreightCapacityStatus::Cancelled && $event->reason !== null) {
            $capacity = $event->capacity;
            $route = implode(' → ', array_filter([$capacity->origin, $capacity->destination]));

            $this->notify($capacity->organization_id, new FreightUpdated('capacity_moderated', $capacity->uuid, $route, $event->reason));
        }
    }

    private function notify(int $organizationId, FreightUpdated $notification): void
    {
        $recipients = Organization::query()->findOrFail($organizationId)->members()->where('is_active', true)->get();

        Notification::send($recipients, $notification);
    }
}
