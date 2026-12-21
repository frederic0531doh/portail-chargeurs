<?php

namespace App\Http\Requests\Api\V1;

use BackedEnum;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Listes de l'API : `?page=2` ou `?page[number]=2&page[size]=50`, et tri `?sort=-created_at`. */
abstract class ListRequest extends FormRequest
{
    private const DEFAULT_SIZE = 20;

    private const MAX_SIZE = 100;

    /** @return list<string> colonnes de tri admises */
    abstract protected function sortable(): array;

    /** Tri par défaut, avec `-` pour l'ordre décroissant. */
    protected function defaultSort(): string
    {
        return '-created_at';
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $sorts = array_merge(...array_map(fn (string $column) => [$column, '-'.$column], $this->sortable()));
        $number = ['sometimes', 'integer', 'min:1', 'max:1000000'];

        return [
            'sort' => ['sometimes', 'string', Rule::in($sorts)],
            'filter' => ['sometimes', 'array'],
            ...(is_array($this->query('page'))
                ? ['page' => ['array:number,size'], 'page.number' => $number, 'page.size' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_SIZE]]
                : ['page' => $number]),
        ];
    }

    /**
     * Filtres d'une liste de dossiers : statuts (une ou plusieurs valeurs, séparées par des virgules) et recherche.
     *
     * @param  class-string<BackedEnum>  $statuses
     * @return array<string, array<int, mixed>>
     */
    protected function fileFilters(string $statuses): array
    {
        return [
            'filter.status' => ['sometimes', 'string', function (string $attribute, mixed $value, Closure $fail) use ($statuses) {
                if (array_diff(explode(',', (string) $value), array_column($statuses::cases(), 'value')) !== []) {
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

    public function paginate(Builder|Relation $query): LengthAwarePaginator
    {
        $sort = $this->validated('sort', $this->defaultSort());
        $page = $this->validated('page', 1);
        $nested = is_array($page);
        $size = (int) ($nested ? $page['size'] ?? self::DEFAULT_SIZE : self::DEFAULT_SIZE);

        $query->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc')->orderBy('id', 'desc');

        $paginator = $query->paginate($size, ['*'], $nested ? 'page[number]' : 'page', (int) ($nested ? $page['number'] ?? 1 : $page));

        // Les liens gardent le tri, les filtres et la forme de pagination de la requête.
        return $paginator->appends([...$this->safe(['sort', 'filter']), ...($nested ? ['page[size]' => $size] : [])]);
    }
}
