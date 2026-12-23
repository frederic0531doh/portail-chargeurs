<?php

namespace App\Http\Requests\Admin;

use App\Actions\ShipperCard\IssueShipperCard;
use App\Models\ShipperCard;
use App\Support\ShipperCard\CardValidity;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Émission d'une carte : numéro saisi par l'agent (format [à fournir]) et échéance. Règles de l'action métier, qui
 * les refait ; les droits sont vérifiés par l'action.
 */
class IssueShipperCardRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return IssueShipperCard::rules($this->card());
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $earliest = CardValidity::earliest($this->card());

        return [
            'number.required' => 'Saisissez le numéro attribué à la carte.',
            'number.unique' => 'Ce numéro est déjà attribué à une autre carte.',
            'number.max' => 'Le numéro compte 50 caractères au plus.',
            'expires_on.required' => 'Saisissez la date d’échéance de la carte.',
            'expires_on.date_format' => 'Saisissez une date valide.',
            'expires_on.after_or_equal' => 'L’échéance doit tomber le '.$earliest->format('d/m/Y').' ou après.',
            'expires_on.before_or_equal' => 'L’échéance doit tomber le '.$earliest->addYears(10)->format('d/m/Y').' au plus tard.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['number' => 'numéro', 'expires_on' => 'échéance'];
    }

    public function card(): ShipperCard
    {
        return $this->route('card');
    }
}
