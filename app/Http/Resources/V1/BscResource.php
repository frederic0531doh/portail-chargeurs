<?php

namespace App\Http\Resources\V1;

use App\Enums\BscDocumentKind;
use App\Models\BscRequest;
use App\Support\Bsc\BscAbilities;
use App\Support\Bsc\RequiredDocuments;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BscRequest */
class BscResource extends JsonResource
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
            'route' => [
                'vessel_name' => $this->vessel_name,
                'voyage_number' => $this->voyage_number,
                'bill_of_lading' => $this->bill_of_lading,
                'port_of_loading' => $this->port_of_loading,
                'port_of_discharge' => $this->port_of_discharge,
                'eta' => $this->eta?->format('Y-m-d'),
                'shipper_name' => $this->shipper_name,
                'consignee_name' => $this->consignee_name,
            ],
            'goods' => [
                'description' => $this->goods_description,
                'hs_code' => $this->hs_code,
                'packaging' => $this->packaging?->value,
                'packaging_label' => $this->packaging?->label(),
                'containers_count' => $this->containers_count,
                'container_numbers' => $this->container_numbers ?? [],
                'gross_weight_kg' => $this->gross_weight_kg === null ? null : (float) $this->gross_weight_kg,
                'fob_value' => $this->fob_value === null ? null : (float) $this->fob_value,
                'currency' => $this->currency,
            ],
            'fee_decision' => $this->fee_decision?->value, // null : pas encore décidé
            'amount_xof' => $this->amount_xof === null ? null : (int) $this->amount_xof,
            'complement_reason' => $this->complement_reason,
            'rejection_reason' => $this->rejection_reason,
            'missing_documents' => $this->isEditable()
                ? array_map(fn (BscDocumentKind $kind) => $kind->value, app(RequiredDocuments::class)->missing($this->resource))
                : [],
            'actions' => BscAbilities::for($request->user(), $this->resource),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'validated_at' => $this->validated_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
