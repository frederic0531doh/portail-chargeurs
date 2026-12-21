<?php

namespace App\Http\Requests\Portail\Freight;

use App\Actions\Freight\PublishFreightCapacity;
use Illuminate\Foundation\Http\FormRequest;

/** Camions disponibles d'un transporteur : mêmes règles que PublishFreightCapacity, capacité « 30,5 » acceptée. */
class StoreFreightCapacityRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return PublishFreightCapacity::normalize($this->all());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return PublishFreightCapacity::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...array_fill_keys(['capacity_t.numeric', 'capacity_t.gt', 'capacity_t.decimal'], __('portail.freight.errors.weight')),
            ...array_fill_keys(['trucks_count.integer', 'trucks_count.min'], __('portail.freight.errors.trucks')),
            'available_from.after_or_equal' => __('portail.freight.errors.available_from'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return collect(array_keys(PublishFreightCapacity::rules()))
            ->mapWithKeys(fn (string $field) => [$field => mb_strtolower(__('portail.freight.fields.'.$field))])->all();
    }
}
