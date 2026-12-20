<?php

namespace App\Http\Resources\V1;

use App\Models\DutDocument;
use App\Support\Dut\DutAbilities;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DutDocument */
class DutResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'client_uuid' => $this->client_uuid,
            'reference' => $this->reference,
            'organization' => ['uuid' => $this->organization->uuid, 'legal_name' => $this->organization->legal_name],
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'carrier' => ['name' => $this->carrier_name],
            'vehicle' => ['tractor_plate' => $this->tractor_plate, 'trailer_plate' => $this->trailer_plate],
            'driver' => ['name' => $this->driver_name, 'phone' => $this->driver_phone, 'license' => $this->driver_license],
            'route' => ['origin' => $this->origin, 'destination' => $this->destination],
            'goods' => [
                'description' => $this->goods_description,
                'weight_kg' => $this->weight_kg === null ? null : (float) $this->weight_kg,
            ],
            'bsc' => $this->bscRequest?->only(['uuid', 'reference']),
            'convoy' => $this->convoy?->only(['uuid', 'reference']),
            'cancellation_reason' => $this->cancellation_reason,
            'actions' => DutAbilities::for($request->user(), $this->resource),
            'departure_at' => $this->departure_at?->toIso8601String(),
            'issued_at' => $this->issued_at?->toIso8601String(),
            'arrived_at' => $this->arrived_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
