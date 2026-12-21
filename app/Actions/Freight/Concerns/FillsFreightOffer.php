<?php

namespace App\Actions\Freight\Concerns;

use App\Models\FreightOffer;
use App\Support\Freight\FreightOfferFields;
use Illuminate\Support\Facades\Validator;

trait FillsFreightOffer
{
    /**
     * Seuls les champs présents changent ; ceux que le chargeur ne remplit pas (statut, attribution…) sont ignorés.
     *
     * @param  array<string, mixed>  $data
     */
    private function fill(FreightOffer $offer, array $data): FreightOffer
    {
        $data = Validator::make(FreightOfferFields::normalize($data), FreightOfferFields::rules())->validate();

        return $offer->fill(FreightOfferFields::attributes($data));
    }
}
