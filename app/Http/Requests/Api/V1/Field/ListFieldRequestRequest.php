<?php

namespace App\Http\Requests\Api\V1\Field;

use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Http\Requests\Api\V1\ListRequest;
use Illuminate\Validation\Rule;

class ListFieldRequestRequest extends ListRequest
{
    protected function sortable(): array
    {
        return ['created_at', 'updated_at', 'submitted_at', 'requested_for', 'reference'];
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->fileFilters(FieldRequestStatus::class),
            'filter.type' => ['sometimes', Rule::enum(FieldRequestType::class)],
        ];
    }
}
