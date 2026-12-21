<?php

namespace App\Actions\Freight;

use App\Actions\Freight\Concerns\LocksFreight;
use App\Enums\FreightOfferStatus;
use App\Events\FreightOfferStatusChanged;
use App\Models\FreightOffer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** awarded → closed (chargeur), une fois le transport fait. */
class CloseFreightOffer
{
    use LocksFreight;

    public function handle(FreightOffer $offer, User $user): FreightOffer
    {
        return DB::transaction(function () use ($offer, $user) {
            $this->lockAs($user, 'close', $offer)->transitionTo(FreightOfferStatus::Closed, $user);
            FreightOfferStatusChanged::dispatch($offer, FreightOfferStatus::Awarded);

            return $offer;
        });
    }
}
