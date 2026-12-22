<?php

namespace App\Http\Resources\V1;

use App\Enums\WarehouseDuration;
use App\Models\FieldRequest;
use App\Support\Field\FieldAbilities;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/** @mixin FieldRequest */
class FieldRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $parking = $this->chosenParking();

        return [
            'uuid' => $this->uuid,
            'client_uuid' => $this->client_uuid,
            'reference' => $this->reference,
            'organization' => ['uuid' => $this->organization->uuid, 'legal_name' => $this->organization->legal_name],
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'requested_for' => $this->requested_for?->toIso8601String(),
            'details' => $this->publicDetails(),
            'parking' => $parking ? ['uuid' => $parking->uuid, 'name' => $parking->name, 'site' => $parking->site->value, 'site_label' => $parking->site->label()] : null,
            'bsc' => $this->bscRequest?->only(['uuid', 'reference']),
            'dut' => $this->dutDocument?->only(['uuid', 'reference']),
            'convoy' => $this->convoy?->only(['uuid', 'reference']),
            'amount_xof' => $this->amount_xof,
            'rejection_reason' => $this->rejection_reason,
            'actions' => FieldAbilities::for($request->user(), $this->resource),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> `details` enregistrés, sans identifiant interne ; libellé de la durée prévue */
    private function publicDetails(): array
    {
        $details = Arr::except($this->details ?? [], 'parking_id');

        if (isset($details['duration'])) {
            $details['duration_label'] = WarehouseDuration::tryFrom($details['duration'])?->label();
        }

        return $details;
    }
}
