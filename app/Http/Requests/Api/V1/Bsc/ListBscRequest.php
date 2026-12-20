<?php

namespace App\Http\Requests\Api\V1\Bsc;

use App\Enums\BscStatus;
use App\Http\Requests\Api\V1\ListRequest;

class ListBscRequest extends ListRequest
{
    protected function sortable(): array
    {
        return ['created_at', 'updated_at', 'submitted_at', 'reference'];
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), ...$this->fileFilters(BscStatus::class)];
    }
}
