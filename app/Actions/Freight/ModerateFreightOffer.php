<?php

namespace App\Actions\Freight;

use App\Actions\Freight\Concerns\LocksFreight;
use App\Actions\Freight\Concerns\RejectsPendingProposals;
use App\Enums\FreightOfferStatus;
use App\Events\FreightOfferStatusChanged;
use App\Exceptions\InvalidTransition;
use App\Models\FreightOffer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** open → cancelled par un agent de l'OIC (modération). Le motif est communiqué au chargeur ; les propositions en attente sont refusées. */
class ModerateFreightOffer
{
    use LocksFreight, RejectsPendingProposals;

    public function handle(FreightOffer $offer, User $agent, string $reason): FreightOffer
    {
        return DB::transaction(function () use ($offer, $agent, $reason) {
            $this->lockAs($agent, 'moderate', $offer);

            if ($offer->status !== FreightOfferStatus::Open) {
                throw new InvalidTransition($offer, $offer->status, FreightOfferStatus::Cancelled);
            }

            $reason = Validator::make(['reason' => trim($reason)], ['reason' => ['required', 'string', 'max:2000']])->validate()['reason'];
            $offer->transitionTo(FreightOfferStatus::Cancelled, $agent, $reason, ['cancellation_reason' => $reason]);
            $this->rejectPendingProposals($offer, $agent);
            FreightOfferStatusChanged::dispatch($offer, FreightOfferStatus::Open, $reason);

            return $offer;
        });
    }
}
