<?php

namespace App\Http\Resources\V1;

use App\Models\Parking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Parc de stationnement. `capacity` et `available` sont `null` tant que l'OIC n'a pas fourni la capacité.
 *
 * @mixin Parking
 */
class ParkingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'site' => $this->site->value,
            'site_label' => $this->site->label(),
            'address' => $this->address,
            'lat' => $this->lat === null ? null : (float) $this->lat,
            'lng' => $this->lng === null ? null : (float) $this->lng,
            'opening_hours' => $this->opening_hours,
            'capacity' => $this->capacity,
            'occupied' => $this->occupied,
            'available' => $this->availableSpaces(),
        ];
    }
}
