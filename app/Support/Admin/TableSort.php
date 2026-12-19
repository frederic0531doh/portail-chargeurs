<?php

namespace App\Support\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Tri d'une file (`?tri=colonne&sens=asc|desc`), limité aux colonnes déclarées. Par défaut : les plus anciens d'abord. */
final readonly class TableSort
{
    private function __construct(public string $column, public string $direction) {}

    /** @param  list<string>  $sortable */
    public static function from(Request $request, array $sortable, string $default = 'created_at', string $direction = 'asc'): self
    {
        $column = $request->query('tri');

        return in_array($column, $sortable, true)
            ? new self($column, $request->query('sens') === 'desc' ? 'desc' : 'asc')
            : new self($default, $direction);
    }

    public function apply(Builder $query): Builder
    {
        return $query->orderBy($this->column, $this->direction)->orderBy($query->getModel()->getQualifiedKeyName(), $this->direction);
    }

    /** Adresse de la page courante triée par cette colonne ; inverse le sens si elle l'est déjà. */
    public function url(string $column): string
    {
        return request()->fullUrlWithQuery([
            'tri' => $column,
            'sens' => $this->column === $column && $this->direction === 'asc' ? 'desc' : 'asc',
            'page' => null,
        ]);
    }
}
