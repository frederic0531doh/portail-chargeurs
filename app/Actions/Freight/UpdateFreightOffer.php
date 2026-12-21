<?php

namespace App\Actions\Freight;

use App\Actions\Freight\Concerns\FillsFreightOffer;
use App\Actions\Freight\Concerns\LocksFreight;
use App\Exceptions\ActionRefused;
use App\Models\FreightOffer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Enregistre quelques champs d'un brouillon. Une offre publiée ne se modifie plus. */
class UpdateFreightOffer
{
    use FillsFreightOffer, LocksFreight;

    /** @param  array<string, mixed>  $data */
    public function handle(FreightOffer $offer, User $user, array $data): FreightOffer
    {
        return DB::transaction(function () use ($offer, $user, $data) {
            $this->lockAs($user, 'update', $offer);

            if (! $offer->isEditable()) {
                throw ActionRefused::because('freight.not_editable', ['status' => $offer->status->label()]);
            }

            $fields = array_keys($this->fill($offer, $data)->getDirty());

            if ($fields !== []) {
                $offer->save();
                $offer->logActivity('freight_offer.updated', ['fields' => $fields], $user);
            }

            return $offer;
        });
    }
}
