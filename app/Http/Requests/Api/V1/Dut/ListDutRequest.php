<?php

namespace App\Http\Requests\Api\V1\Dut;

use App\Enums\DutStatus;
use App\Http\Requests\Api\V1\ListRequest;

class ListDutRequest extends ListRequest
{
    protected function sortable(): array
    {
        return ['created_at', 'updated_at', 'issued_at', 'departure_at', 'reference'];
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), ...$this->fileFilters(DutStatus::class)];
    }
}
