<?php

namespace App\Actions\Freight;

use App\Actions\Freight\Concerns\LocksFreight;
use App\Enums\FreightOfferStatus;
use App\Events\FreightOfferStatusChanged;
use App\Exceptions\InvalidTransition;
use App\Models\FreightOffer;
use App\Models\User;
use App\Support\Freight\FreightOfferFields;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;

/**
 * draft → open (chargeur). Contrôle complet des valeurs enregistrées ; les erreurs portent le nom du champ. Sans date de
 * clôture, l'offre se clôt à la fin du jour d'enlèvement.
 */
class PublishFreightOffer
{
    use LocksFreight;

    public function handle(FreightOffer $offer, User $user): FreightOffer
    {
        return DB::transaction(function () use ($offer, $user) {
            $this->lockAs($user, 'publish', $offer);

            // Avant le contrôle des champs : une offre déjà publiée donne 409, pas 422.
            if (! $offer->status->canTransitionTo(FreightOfferStatus::Open)) {
                throw new InvalidTransition($offer, $offer->status, FreightOfferStatus::Open);
            }

            $values = FreightOfferFields::values($offer);
            Validator::make($values, FreightOfferFields::publishRules())
                ->after(fn (ValidatorInstance $validator) => FreightOfferFields::checkDates($validator, $values))
                ->validate();

            $offer->transitionTo(FreightOfferStatus::Open, $user, attributes: [
                'published_at' => now(),
                'closing_at' => $offer->closing_at ?? FreightOfferFields::defaultClosing($offer->pickup_date),
            ]);
            FreightOfferStatusChanged::dispatch($offer, FreightOfferStatus::Draft);

            return $offer;
        });
    }
}
