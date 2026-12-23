<?php

namespace App\Http\Requests\Api\V1\Seminar;

use App\Enums\SeminarKind;
use App\Http\Requests\Api\V1\ListRequest;
use Illuminate\Validation\Rule;

class ListSeminarRequest extends ListRequest
{
    protected function sortable(): array
    {
        return ['starts_at'];
    }

    protected function defaultSort(): string
    {
        return 'starts_at';
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'filter.kind' => ['sometimes', Rule::enum(SeminarKind::class)],
            'filter.city' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
