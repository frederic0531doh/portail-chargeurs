<?php

namespace App\Http\Requests\Admin;

use App\Actions\Field\SaveParking;
use App\Http\Requests\Admin\Concerns\NormalizesAdminInput;
use Illuminate\Foundation\Http\FormRequest;

/** Parc de stationnement : règles du domaine. Les droits sont vérifiés par l'action métier. */
class SaveParkingRequest extends FormRequest
{
    use NormalizesAdminInput;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return SaveParking::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'nom', 'site' => 'zone', 'address' => 'adresse', 'lat' => 'latitude', 'lng' => 'longitude', 'capacity' => 'capacité', 'opening_hours' => 'horaires', 'is_active' => 'ouvert'];
    }

    /** Champs vides enregistrés comme inconnus (`[à fournir]`). */
    protected function prepareForValidation(): void
    {
        $this->normalizeDecimals(['lat', 'lng']);
        $this->normalizeIntegers(['capacity']);

        foreach (['address', 'opening_hours'] as $field) {
            if (is_string($value = $this->input($field))) {
                $this->merge([$field => trim($value) === '' ? null : trim($value)]);
            }
        }
    }
}
