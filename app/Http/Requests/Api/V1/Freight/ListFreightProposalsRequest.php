<?php

namespace App\Http\Requests\Api\V1\Freight;

use App\Enums\FreightProposalStatus;
use App\Http\Requests\Api\V1\ListRequest;

class ListFreightProposalsRequest extends ListRequest
{
    protected function sortable(): array
    {
        return ['created_at'];
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), ...$this->fileFilters(FreightProposalStatus::class)];
    }
}
