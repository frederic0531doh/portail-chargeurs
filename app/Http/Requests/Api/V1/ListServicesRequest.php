<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\ServiceCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListServicesRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'filter' => ['sometimes', 'array'],
            'filter.category' => ['sometimes', Rule::enum(ServiceCategory::class)],
        ];
    }
}
