<?php

namespace App\Http\Requests\Admin;

use App\Actions\ShipperCard\CloseShipperCardRenewal;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Motif du refus d'une demande de carte ou de la clôture d'un renouvellement (même règle dans RefuseShipperCardRequest
 * et CloseShipperCardRenewal), lu par le chargeur. Les droits sont vérifiés par l'action.
 */
class ShipperCardReasonRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return CloseShipperCardRenewal::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'Saisissez le motif : le chargeur le lira.',
            'reason.max' => 'Le motif compte 500 caractères au plus.',
        ];
    }

    public function reason(): string
    {
        return $this->validated('reason');
    }
}
