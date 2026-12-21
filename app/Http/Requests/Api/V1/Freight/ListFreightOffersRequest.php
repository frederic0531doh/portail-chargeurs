<?php

namespace App\Http\Requests\Api\V1\Freight;

use App\Enums\TruckType;
use App\Http\Requests\Api\V1\ListRequest;
use App\Models\FreightOffer;
use App\Support\Freight\FreightOfferFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Place de marché : filtres origine, destination, marchandise, type de camion et date d'enlèvement. */
class ListFreightOffersRequest extends ListRequest
{
    protected function sortable(): array
    {
        return ['published_at', 'closing_at', 'pickup_date', 'weight_t'];
    }

    protected function defaultSort(): string
    {
        return '-published_at';
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'filter.origin' => ['sometimes', 'nullable', 'string', 'max:100'],
            'filter.destination' => ['sometimes', 'nullable', 'string', 'max:100'],
            'filter.goods' => ['sometimes', 'nullable', 'string', 'max:100'],
            'filter.truck_type' => ['sometimes', 'nullable', Rule::enum(TruckType::class)],
            'filter.date' => ['sometimes', 'nullable', ...FreightOfferFields::dateRules()],
        ];
    }

    /** @param  Builder<FreightOffer>  $query */
    public function applyFilters(Builder $query): void
    {
        foreach (['origin' => ['origin'], 'destination' => ['destination'], 'goods' => ['goods_type', 'goods_description']] as $filter => $columns) {
            if ($term = self::term($this->validated("filter.{$filter}"))) {
                $query->where(fn (Builder $query) => array_map(fn (string $column) => $query->orWhereLike($column, "%{$term}%"), $columns));
            }
        }

        if ($truckType = $this->validated('filter.truck_type')) {
            $query->where('truck_type', $truckType);
        }

        if ($date = $this->validated('filter.date')) {
            $query->whereDate('pickup_date', '>=', $date);
        }
    }

    public static function term(?string $value): ?string
    {
        $term = trim(str_replace(['\\', '%', '_'], '', (string) $value));

        return $term === '' ? null : $term;
    }
}
