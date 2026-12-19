<?php

namespace App\Http\Requests\Api\V1\Bsc;

use App\Support\Bsc\BscFields;
use Illuminate\Foundation\Http\FormRequest;

/** Champs facultatifs : seuls ceux qui sont présents changent. Tout autre champ est ignoré. */
class UpdateBscRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(BscFields::normalize($this->all()));
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return BscFields::rules();
    }
}
