<?php

namespace App\Http\Requests\Api\V1\Convoy;

use App\Http\Requests\Api\V1\ListRequest;

class ListVehicleRequest extends ListRequest
{
    protected function sortable(): array
    {
        return ['plate', 'created_at'];
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), 'filter.q' => ['sometimes', 'nullable', 'string', 'max:100']];
    }
}
