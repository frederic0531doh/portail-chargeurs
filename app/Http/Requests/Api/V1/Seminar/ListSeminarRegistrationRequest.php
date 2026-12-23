<?php

namespace App\Http\Requests\Api\V1\Seminar;

use App\Enums\SeminarRegistrationStatus;
use App\Http\Requests\Api\V1\ListRequest;

class ListSeminarRegistrationRequest extends ListRequest
{
    protected function sortable(): array
    {
        return ['created_at'];
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->fileFilters(SeminarRegistrationStatus::class),
            'filter.session' => ['sometimes', 'uuid'],
        ];
    }
}
