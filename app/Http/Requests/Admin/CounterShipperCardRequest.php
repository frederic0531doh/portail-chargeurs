<?php

namespace App\Http\Requests\Admin;

use App\Actions\ShipperCard\IssueShipperCardAtCounter;
use App\Models\Organization;
use App\Models\ShipperCard;
use App\Support\ShipperCard\CardValidity;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Carte créée au guichet : structure choisie par son `uuid`, numéro saisi par l'agent (format [à fournir]) et échéance.
 * Règles de l'action (IssueShipperCardAtCounter::rules()), qui les refait avec les droits et l'état de la structure.
 */
class CounterShipperCardRequest extends FormRequest
{
    private ?Organization $organization = null;

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $organization = $this->organization();

        return [
            'organization' => ['required', 'uuid', 'exists:organizations,uuid'],
            ...$organization ? IssueShipperCardAtCounter::rules($organization) : [],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $earliest = CardValidity::earliest(new ShipperCard);

        return [
            'organization.required' => 'Choisissez la structure.',
            'organization.uuid' => 'Choisissez une structure de la liste.',
            'organization.exists' => 'Cette structure est introuvable.',
            'number.required' => 'Saisissez le numéro attribué à la carte.',
            'number.unique' => 'Ce numéro est déjà attribué à une autre carte.',
            'number.max' => 'Le numéro compte 50 caractères au plus.',
            'expires_on.required' => 'Saisissez la date d’échéance de la carte.',
            'expires_on.date_format' => 'Saisissez une date valide.',
            'expires_on.after_or_equal' => 'L’échéance doit tomber le '.$earliest->format('d/m/Y').' ou après.',
            'expires_on.before_or_equal' => 'L’échéance doit tomber le '.$earliest->addYears(10)->format('d/m/Y').' au plus tard.',
        ];
    }

    /** Structure choisie, ou null si l'identifiant est absent ou inconnu. */
    public function organization(): ?Organization
    {
        $uuid = $this->input('organization');

        if (! is_string($uuid) || ! preg_match('/^[0-9a-f-]{36}$/i', $uuid)) {
            return null;
        }

        return $this->organization ??= Organization::query()->where('uuid', $uuid)->first();
    }
}
