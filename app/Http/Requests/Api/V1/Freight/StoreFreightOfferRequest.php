<?php

namespace App\Http\Requests\Api\V1\Freight;

use App\Actions\Freight\CreateFreightOffer;

class StoreFreightOfferRequest extends UpdateFreightOfferRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CreateFreightOffer::rules();
    }
}
