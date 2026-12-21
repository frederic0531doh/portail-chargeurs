<?php

namespace App\Http\Requests\Portail\Freight;

use App\Actions\Freight\SubmitFreightProposal;
use Illuminate\Foundation\Http\FormRequest;

/** Proposition d'un transporteur : prix saisi avec ou sans espaces (« 1 250 000 »), nombre de camions, message. */
class StoreFreightProposalRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function validationData(): array
    {
        $data = [];

        foreach (['price_xof', 'trucks_count', 'message'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $value = trim($field === 'message' ? $value : preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $value));
                $value = $value === '' ? null : $value;
            }

            if ($value !== null || $field === 'price_xof') {
                $data[$field] = $value;
            }
        }

        return $data;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return SubmitFreightProposal::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'price_xof.required' => __('portail.freight.errors.price_required'),
            ...array_fill_keys(['price_xof.integer', 'price_xof.min'], __('portail.freight.errors.price')),
            ...array_fill_keys(['trucks_count.integer', 'trucks_count.min'], __('portail.freight.errors.trucks')),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'price_xof' => mb_strtolower(__('portail.freight.fields.price_xof')),
            'trucks_count' => mb_strtolower(__('portail.freight.fields.trucks_count')),
            'message' => mb_strtolower(__('portail.freight.fields.message')),
        ];
    }
}
