<?php

namespace App\Http\Requests\Api\V1\Dut;

use App\Support\Dut\DutFields;
use Illuminate\Foundation\Http\FormRequest;

/** Champs facultatifs : seuls ceux qui sont présents changent. Tout autre champ est ignoré. */
class UpdateDutRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(DutFields::normalize($this->all()));
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return DutFields::rules();
    }
}
