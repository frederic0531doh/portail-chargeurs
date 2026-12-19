<?php

namespace App\Http\Requests\Api\V1;

use App\Support\PayableTypes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Aucun montant n'est lu dans la requête : il vient du dossier. */
class StorePaymentRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'payable_type' => ['required', 'string', Rule::in(array_keys(PayableTypes::MODELS))],
            'payable_uuid' => ['required', 'uuid'],
        ];
    }
}
