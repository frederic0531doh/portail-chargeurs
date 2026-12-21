<?php

namespace App\Http\Requests\Api\V1\Freight;

use App\Support\Freight\FreightOfferFields;
use Illuminate\Foundation\Http\FormRequest;

/** Champs facultatifs : seuls ceux qui sont présents changent. Tout autre champ est ignoré. */
class UpdateFreightOfferRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(FreightOfferFields::normalize($this->all()));
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return FreightOfferFields::rules();
    }
}
