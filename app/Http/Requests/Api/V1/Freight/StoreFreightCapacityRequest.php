<?php

namespace App\Http\Requests\Api\V1\Freight;

use App\Actions\Freight\PublishFreightCapacity;
use Illuminate\Foundation\Http\FormRequest;

class StoreFreightCapacityRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->replace(PublishFreightCapacity::normalize($this->all()));
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return PublishFreightCapacity::rules();
    }
}
