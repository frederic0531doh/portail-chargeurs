<?php

namespace App\Http\Requests\Api\V1\Freight;

use App\Enums\FreightOfferStatus;
use App\Http\Requests\Api\V1\ListRequest;

class ListMyFreightOffersRequest extends ListRequest
{
    protected function sortable(): array
    {
        return ['created_at', 'updated_at', 'published_at', 'pickup_date', 'reference'];
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), ...$this->fileFilters(FreightOfferStatus::class)];
    }
}
