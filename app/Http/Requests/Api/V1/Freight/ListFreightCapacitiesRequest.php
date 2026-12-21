<?php

namespace App\Http\Requests\Api\V1\Freight;

use App\Enums\TruckType;
use App\Http\Requests\Api\V1\ListRequest;
use App\Models\FreightCapacity;
use App\Support\Freight\FreightOfferFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Camions disponibles : filtres origine, destination, type de camion et jour de disponibilité. */
class ListFreightCapacitiesRequest extends ListRequest
{
    protected function sortable(): array
    {
        return ['available_from', 'created_at', 'capacity_t'];
    }

    protected function defaultSort(): string
    {
        return 'available_from';
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'filter.origin' => ['sometimes', 'nullable', 'string', 'max:100'],
            'filter.destination' => ['sometimes', 'nullable', 'string', 'max:100'],
            'filter.truck_type' => ['sometimes', 'nullable', Rule::enum(TruckType::class)],
            'filter.date' => ['sometimes', 'nullable', ...FreightOfferFields::dateRules()],
        ];
    }

    /** @param  Builder<FreightCapacity>  $query */
    public function applyFilters(Builder $query): void
    {
        foreach (['origin', 'destination'] as $column) {
            if ($term = ListFreightOffersRequest::term($this->validated("filter.{$column}"))) {
                $query->whereLike($column, "%{$term}%");
            }
        }

        if ($truckType = $this->validated('filter.truck_type')) {
            $query->where('truck_type', $truckType);
        }

        if ($date = $this->validated('filter.date')) {
            $query->whereDate('available_from', '<=', $date)->whereRaw('coalesce(available_to, available_from) >= ?', [$date]);
        }
    }
}
