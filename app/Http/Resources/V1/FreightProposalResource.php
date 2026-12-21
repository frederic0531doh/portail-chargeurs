<?php

namespace App\Http\Resources\V1;

use App\Models\FreightProposal;
use App\Support\Freight\FreightAbilities;
use App\Support\Freight\FreightContacts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Proposition : attend `organization`, `offer` et `offer.organization`.
 *
 * @mixin FreightProposal
 */
class FreightProposalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $mine = FreightAbilities::isMember($user, $this->organization_id);

        return [
            'uuid' => $this->uuid,
            'offer' => [
                'uuid' => $this->offer->uuid,
                'reference' => $this->offer->reference,
                'status' => $this->offer->status->value,
                'route' => ['origin' => $this->offer->origin, 'destination' => $this->offer->destination],
            ],
            'is_mine' => $mine,
            'carrier' => $mine ? null : FreightContacts::for($user, $this->organization),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'price_xof' => $this->price_xof,
            'trucks_count' => $this->trucks_count,
            'message' => $this->message,
            'actions' => FreightAbilities::proposal($user, $this->resource),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
