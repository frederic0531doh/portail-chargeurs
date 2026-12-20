<?php

namespace App\Http\Resources\V1;

use App\Models\Convoy;
use App\Support\Convoy\ConvoyAbilities;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Convoy — attend `organization`, `destinationCheckpoint` et `vehicles_count`. */
class ConvoyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'reference' => $this->reference,
            'organization' => ['uuid' => $this->organization->uuid, 'legal_name' => $this->organization->legal_name],
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'route' => ['origin' => $this->origin, 'destination' => $this->destination],
            'destination_zone' => $this->destinationCheckpoint?->only(['uuid', 'name']),
            'escorted' => (bool) $this->escorted,
            'eta' => $this->eta?->toIso8601String(),
            'departed_at' => $this->departed_at?->toIso8601String(),
            'arrived_at' => $this->arrived_at?->toIso8601String(),
            'last_position_at' => $this->last_position_at?->toIso8601String(),
            'progress' => $this->knownProgress(), // null : inconnue
            'vehicles_count' => (int) $this->vehicles_count,
            'actions' => ConvoyAbilities::for($request->user(), $this->resource),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
