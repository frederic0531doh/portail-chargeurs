<?php

namespace App\Http\Requests\Admin;

use App\Actions\Convoy\AssignVehicleTracker;
use Illuminate\Foundation\Http\FormRequest;

/** Boîtier GPS d'un véhicule : règles du domaine ; vide = boîtier retiré. Les droits sont vérifiés par l'action métier. */
class AssignTrackerRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return AssignVehicleTracker::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['tracker_id' => 'identifiant du boîtier'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['tracker_id.regex' => 'L’identifiant du boîtier ne peut contenir que des lettres sans accent, des chiffres et les signes . _ : -'];
    }

    public function trackerId(): ?string
    {
        return $this->validated('tracker_id');
    }
}
