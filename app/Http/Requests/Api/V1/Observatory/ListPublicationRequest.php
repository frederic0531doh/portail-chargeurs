<?php

namespace App\Http\Requests\Api\V1\Observatory;

use App\Enums\PublicationKind;
use App\Http\Requests\Api\V1\ListRequest;
use Illuminate\Validation\Rule;

class ListPublicationRequest extends ListRequest
{
    protected function sortable(): array
    {
        return ['published_at'];
    }

    protected function defaultSort(): string
    {
        return '-published_at';
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), 'filter.kind' => ['sometimes', Rule::enum(PublicationKind::class)]];
    }
}
