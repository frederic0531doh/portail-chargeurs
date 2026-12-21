<?php

namespace App\Http\Requests\Admin;

use App\Actions\Convoy\SaveCheckpoint;
use Illuminate\Foundation\Http\FormRequest;

/** Point de contrôle ou zone : règles du domaine. Les droits sont vérifiés par l'action métier. */
class SaveCheckpointRequest extends FormRequest
{
    /** Virgule décimale acceptée, comme elle s'affiche en français. */
    protected function prepareForValidation(): void
    {
        foreach (['lat', 'lng'] as $field) {
            if (is_string($value = $this->input($field))) {
                $this->merge([$field => str_replace(',', '.', $value)]);
            }
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return SaveCheckpoint::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'nom', 'kind' => 'type', 'lat' => 'latitude', 'lng' => 'longitude', 'radius_m' => 'rayon'];
    }
}
