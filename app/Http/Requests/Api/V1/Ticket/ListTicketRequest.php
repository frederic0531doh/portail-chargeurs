<?php

namespace App\Http\Requests\Api\V1\Ticket;

use App\Enums\TicketStatus;
use App\Http\Requests\Api\V1\ListRequest;

class ListTicketRequest extends ListRequest
{
    protected function sortable(): array
    {
        return ['created_at', 'updated_at'];
    }

    protected function defaultSort(): string
    {
        return '-updated_at';
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), ...$this->fileFilters(TicketStatus::class)];
    }
}
