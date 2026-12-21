<?php

namespace App\Http\Requests\Api\V1\Freight;

use App\Enums\FreightCapacityStatus;
use App\Http\Requests\Api\V1\ListRequest;

class ListMyFreightCapacitiesRequest extends ListRequest
{
    protected function sortable(): array
    {
        return ['created_at', 'available_from'];
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), ...$this->fileFilters(FreightCapacityStatus::class)];
    }
}
