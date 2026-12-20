<?php

namespace App\Http\Requests\Api\V1\Convoy;

use App\Actions\Convoy\CreateVehicle;
use Illuminate\Foundation\Http\FormRequest;

/** `plate` et `type` ; tout autre champ, `tracker_id` compris, est ignoré. */
class StoreVehicleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->replace(CreateVehicle::normalize($this->only(['plate', 'type'])));
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CreateVehicle::rules();
    }
}
