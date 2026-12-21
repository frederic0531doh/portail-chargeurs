<?php

namespace App\Http\Requests\Portail\Convoy;

use App\Actions\Convoy\CreateVehicle;
use Illuminate\Foundation\Http\FormRequest;

/** Nouveau véhicule de la structure : immatriculation au format du DUT, type facultatif. */
class StoreVehicleRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return CreateVehicle::normalize([
            'plate' => $this->input('plate'),
            'type' => $this->filled('type') ? $this->input('type') : null,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CreateVehicle::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['plate.regex' => __('portail.dut.errors.plate')];
    }
}
