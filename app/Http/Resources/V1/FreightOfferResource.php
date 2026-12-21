<?php

namespace App\Http\Resources\V1;

use App\Models\FreightOffer;
use App\Support\Freight\FreightAbilities;
use App\Support\Freight\FreightContacts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Offre de fret. Attend `organization` et `proposals_count` (propositions non retirées) ; `has_pending_proposal`
 * (structure active) évite une requête par offre pour `actions.can_propose`.
 *
 * @mixin FreightOffer
 */
class FreightOfferResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $mine = FreightAbilities::isMember($user, $this->organization_id);

        return [
            'uuid' => $this->uuid,
            'client_uuid' => $mine ? $this->client_uuid : null,
            'reference' => $this->reference,
            'is_mine' => $mine,
            'organization' => $mine ? ['uuid' => $this->organization->uuid, 'legal_name' => $this->organization->legal_name] : null,
            'contact' => $mine ? null : FreightContacts::for($user, $this->organization),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'route' => ['origin' => $this->origin, 'destination' => $this->destination],
            'goods' => [
                'type' => $this->goods_type,
                'description' => $this->goods_description,
                'weight_t' => $this->weight_t === null ? null : (float) $this->weight_t,
            ],
            'truck_type' => $this->truck_type?->value,
            'truck_type_label' => $this->truck_type?->label(),
            'pickup_date' => $this->pickup_date?->format('Y-m-d'),
            'closing_at' => $this->closing_at?->toIso8601String(),
            'budget_xof' => $this->budget_xof,
            'proposals_count' => (int) $this->proposals_count,
            'cancellation_reason' => $mine ? $this->cancellation_reason : null,
            'published_at' => $this->published_at?->toIso8601String(),
            'actions' => FreightAbilities::offer($user, $this->resource),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
