<?php

namespace App\Http\Requests\Admin;

use App\Actions\Bsc\CorrectBscFees;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Correction des frais d'un BSC. `current_amount_xof` : montant affiché à l'agent, jamais facultatif. */
class CorrectBscFeeRequest extends BscFeeRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CorrectBscFees::rules();
    }

    public function currentAmount(): ?int
    {
        return $this->integerOrNull('current_amount_xof');
    }

    public function reason(): string
    {
        return $this->validated('reason');
    }

    /** Montant affiché absent ou illisible : même réponse qu'une page périmée, car l'agent ne voit pas ce champ caché. */
    protected function failedValidation(Validator $validator): void
    {
        if ($validator->errors()->has('current_amount_xof')) {
            throw new HttpResponseException(redirect()->route('admin.bsc.show', $this->route('bsc'))->with('error', __('domain.bsc_fee_outdated')));
        }

        parent::failedValidation($validator);
    }
}
