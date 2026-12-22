<?php

namespace App\Http\Requests\Admin;

use App\Actions\Field\ConfirmFieldRequest;
use App\Http\Requests\Admin\Concerns\NormalizesAdminInput;
use Illuminate\Foundation\Http\FormRequest;

/** Confirmation d'une demande de terrain : montant facultatif en XOF, équipe d'escorte. Les droits sont vérifiés par l'action. */
class FieldConfirmationRequest extends FormRequest
{
    use NormalizesAdminInput;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ConfirmFieldRequest::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'amount_xof.integer' => 'Saisissez un montant entier en francs CFA, sans décimale, ou laissez le champ vide.',
            'amount_xof.min' => 'Saisissez un montant supérieur à zéro, ou laissez le champ vide.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['amount_xof' => 'montant', 'team_label' => 'équipe'];
    }

    public function amount(): ?int
    {
        $value = $this->validated('amount_xof');

        return $value === null ? null : (int) $value;
    }

    public function teamLabel(): ?string
    {
        return $this->stringOrNull('team_label');
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeIntegers(['amount_xof']);
    }
}
