<?php

namespace App\Http\Requests\Api\V1\Bsc;

use App\Enums\BscStatus;
use App\Http\Requests\Api\V1\ListRequest;
use Closure;

class ListBscRequest extends ListRequest
{
    protected function sortable(): array
    {
        return ['created_at', 'updated_at', 'submitted_at', 'reference'];
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            // Une ou plusieurs valeurs, séparées par des virgules.
            'filter.status' => ['sometimes', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (array_diff(explode(',', (string) $value), array_column(BscStatus::cases(), 'value')) !== []) {
                    $fail('validation.in')->translate();
                }
            }],
            'filter.q' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    /** @return list<string> */
    public function statuses(): array
    {
        $statuses = $this->validated('filter.status');

        return $statuses === null ? [] : explode(',', $statuses);
    }
}
