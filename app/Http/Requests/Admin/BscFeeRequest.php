<?php

namespace App\Http\Requests\Admin;

use App\Actions\Bsc\ValidateBscRequest;
use App\Enums\BscFeeDecision;
use Illuminate\Foundation\Http\FormRequest;

/** Décision de frais d'un BSC : un montant en XOF, ou « sans frais ». Les droits sont vérifiés par l'action métier. */
class BscFeeRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ValidateBscRequest::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'fee_decision.required' => 'Choisissez un montant à payer, ou « sans frais ».',
            'amount_xof.required_if' => 'Saisissez le montant à payer.',
            'amount_xof.prohibited_if' => 'Ne saisissez aucun montant avec « sans frais ».',
            'amount_xof.integer' => 'Saisissez un montant entier en francs CFA, sans décimale.',
            'amount_xof.min' => 'Saisissez un montant supérieur à zéro, ou choisissez « sans frais ».',
        ];
    }

    public function decision(): BscFeeDecision
    {
        return BscFeeDecision::from($this->validated('fee_decision'));
    }

    public function amount(): ?int
    {
        return $this->integerOrNull('amount_xof');
    }

    /** « 25 000 » est accepté ; toute autre écriture est refusée, jamais devinée. */
    protected function prepareForValidation(): void
    {
        if (is_string($amount = $this->input('amount_xof'))) {
            $this->merge(['amount_xof' => preg_replace('/\s+/u', '', $amount)]);
        }
    }

    protected function integerOrNull(string $key): ?int
    {
        $value = $this->validated($key);

        return $value === null ? null : (int) $value;
    }
}
