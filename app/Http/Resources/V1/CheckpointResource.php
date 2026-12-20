<?php

namespace App\Http\Resources\V1;

use App\Models\Checkpoint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Checkpoint */
class CheckpointResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'lat' => (float) $this->lat,
            'lng' => (float) $this->lng,
            'radius_m' => $this->radius_m,
        ];
    }
}
