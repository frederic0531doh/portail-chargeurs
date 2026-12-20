<?php

namespace App\Http\Resources\V1;

use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Vehicle — l'identifiant du boîtier GPS n'est jamais renvoyé. Attend `activeConvoys` chargé. */
class VehicleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'plate' => $this->plate,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'tracked' => $this->isTracked(),
            'active_convoy' => $this->activeConvoys->first()?->only(['uuid', 'reference']),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
