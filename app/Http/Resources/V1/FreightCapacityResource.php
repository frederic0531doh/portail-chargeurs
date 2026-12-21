<?php

namespace App\Http\Resources\V1;

use App\Models\FreightCapacity;
use App\Support\Freight\FreightAbilities;
use App\Support\Freight\FreightContacts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Camions disponibles : attend `organization`.
 *
 * @mixin FreightCapacity
 */
class FreightCapacityResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $mine = FreightAbilities::isMember($user, $this->organization_id);

        return [
            'uuid' => $this->uuid,
            'is_mine' => $mine,
            'organization' => $mine ? ['uuid' => $this->organization->uuid, 'legal_name' => $this->organization->legal_name] : null,
            'contact' => $mine ? null : FreightContacts::for($user, $this->organization),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'route' => ['origin' => $this->origin, 'destination' => $this->destination],
            'truck_type' => $this->truck_type->value,
            'truck_type_label' => $this->truck_type->label(),
            'capacity_t' => (float) $this->capacity_t,
            'trucks_count' => $this->trucks_count,
            'available_from' => $this->available_from?->format('Y-m-d'),
            'available_to' => $this->available_to?->format('Y-m-d'),
            'cancellation_reason' => $mine ? $this->cancellation_reason : null,
            'actions' => FreightAbilities::capacity($user, $this->resource),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
