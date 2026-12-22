<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Entrée d'un camion : immatriculation (format contrôlé par l'action CheckInTruck) et, si elle existe, la réservation
 * confirmée de ce parc. Les droits sont vérifiés par l'action métier.
 */
class CheckInTruckRequest extends FormRequest
{
    /** Le formulaire est sur la page du parc ou sur la fiche, avec d'autres : ses erreurs restent à part. */
    protected $errorBag = 'checkin';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'plate' => ['required', 'string', 'max:20'],
            'field_request' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['plate' => 'immatriculation', 'field_request' => 'réservation'];
    }

    public function plate(): string
    {
        return $this->validated('plate');
    }

    public function reservation(): ?string
    {
        return $this->validated('field_request');
    }
}
