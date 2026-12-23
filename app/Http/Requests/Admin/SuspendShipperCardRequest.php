<?php

namespace App\Http\Requests\Admin;

use App\Actions\ShipperCard\SuspendShipperCard;
use Illuminate\Foundation\Http\FormRequest;

/** Suspension d'une carte : motif obligatoire, lu par le chargeur. Les droits sont vérifiés par l'action. */
class SuspendShipperCardRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return SuspendShipperCard::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'Saisissez le motif de la suspension : le chargeur le lira.',
            'reason.max' => 'Le motif compte 500 caractères au plus.',
        ];
    }

    public function reason(): string
    {
        return $this->validated('reason');
    }
}
