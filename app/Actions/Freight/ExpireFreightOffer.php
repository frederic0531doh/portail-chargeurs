<?php

namespace App\Actions\Freight;

use App\Actions\Freight\Concerns\LocksFreight;
use App\Actions\Freight\Concerns\RejectsPendingProposals;
use App\Enums\FreightOfferStatus;
use App\Events\FreightOfferStatusChanged;
use App\Models\FreightOffer;
use Illuminate\Support\Facades\DB;

/**
 * open → expired (système), une fois la date de clôture passée. Sans effet sur une offre qui n'est plus ouverte, ou dont
 * la clôture n'est pas encore atteinte : la commande planifiée peut repasser sans risque.
 */
class ExpireFreightOffer
{
    use LocksFreight, RejectsPendingProposals;

    public function handle(FreightOffer $offer): FreightOffer
    {
        return DB::transaction(function () use ($offer) {
            $this->lock($offer);

            if ($offer->status !== FreightOfferStatus::Open || $offer->closing_at === null || $offer->closing_at->isFuture()) {
                return $offer;
            }

            $offer->transitionTo(FreightOfferStatus::Expired);
            $this->rejectPendingProposals($offer, null);
            FreightOfferStatusChanged::dispatch($offer, FreightOfferStatus::Open);

            return $offer;
        });
    }
}
