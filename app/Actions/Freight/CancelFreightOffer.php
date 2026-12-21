<?php

namespace App\Actions\Freight;

use App\Actions\Freight\Concerns\LocksFreight;
use App\Actions\Freight\Concerns\RejectsPendingProposals;
use App\Enums\FreightOfferStatus;
use App\Events\FreightOfferStatusChanged;
use App\Models\FreightOffer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** draft ou open → cancelled (chargeur). Les propositions en attente sont refusées. */
class CancelFreightOffer
{
    use LocksFreight, RejectsPendingProposals;

    public function handle(FreightOffer $offer, User $user): FreightOffer
    {
        return DB::transaction(function () use ($offer, $user) {
            $from = $this->lockAs($user, 'cancel', $offer)->status;
            $offer->transitionTo(FreightOfferStatus::Cancelled, $user);
            $this->rejectPendingProposals($offer, $user);
            FreightOfferStatusChanged::dispatch($offer, $from);

            return $offer;
        });
    }
}
