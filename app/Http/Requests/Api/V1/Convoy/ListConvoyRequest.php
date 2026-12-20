<?php

namespace App\Http\Requests\Api\V1\Convoy;

use App\Enums\ConvoyStatus;
use App\Http\Requests\Api\V1\ListRequest;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\Cursor;
use Illuminate\Validation\ValidationException;

/** Liste longue : pagination par curseur, `?page[size]=20&page[cursor]=…`, tri `created_at` ou `-created_at`. */
class ListConvoyRequest extends ListRequest
{
    private const DEFAULT_SIZE = 20;

    protected function sortable(): array
    {
        return ['created_at'];
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $rules = array_filter(parent::rules(), fn (string $key) => ! str_starts_with($key, 'page'), ARRAY_FILTER_USE_KEY);

        return [
            ...$rules,
            ...$this->fileFilters(ConvoyStatus::class),
            'page' => ['sometimes', 'array:size,cursor'],
            'page.size' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page.cursor' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function cursorPaginate(Builder|Relation $query): CursorPaginator
    {
        $sort = $this->validated('sort', '-created_at');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $size = (int) $this->validated('page.size', self::DEFAULT_SIZE);
        $cursor = $this->validated('page.cursor');

        $paginator = $query->orderBy('created_at', $direction)->orderBy('id', $direction)
            ->cursorPaginate($size, ['*'], 'page[cursor]', $cursor ? (Cursor::fromEncoded($cursor) ?? throw ValidationException::withMessages(['page.cursor' => __('validation.regex', ['attribute' => 'page.cursor'])])) : null);

        return $paginator->appends([...$this->safe(['sort', 'filter']), 'page[size]' => $size]);
    }
}
