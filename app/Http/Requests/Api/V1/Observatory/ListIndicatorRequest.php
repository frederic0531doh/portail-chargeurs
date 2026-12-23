<?php

namespace App\Http\Requests\Api\V1\Observatory;

use App\Enums\TransportMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListIndicatorRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $period = ['sometimes', 'string', 'regex:/^(19|20)\d{2}-(0[1-9]|1[0-2])$/'];

        return [
            'filter' => ['sometimes', 'array'],
            'filter.mode' => ['sometimes', Rule::enum(TransportMode::class)],
            'filter.key' => ['sometimes', 'string', 'max:100'],
            'filter.from' => $period,
            'filter.to' => $period,
        ];
    }
}
