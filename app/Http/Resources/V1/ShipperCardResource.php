<?php

namespace App\Http\Resources\V1;

use App\Models\ShipperCard;
use App\Support\ShipperCard\CardAbilities;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ShipperCard */
class ShipperCardResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $payment = $this->requestPayment();

        return [
            'uuid' => $this->uuid,
            'number' => $this->number, // null avant l'émission ; format [à fournir]
            'organization' => ['uuid' => $this->organization->uuid, 'legal_name' => $this->organization->legal_name],
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'issued_at' => $this->issued_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'days_left' => $this->daysLeft(),
            'is_valid' => $this->isValid(),
            'request' => $this->hasOpenRequest() ? [
                'kind' => $this->isIssued() ? 'renewal' : 'first',
                'requested_at' => $this->requested_at->toIso8601String(),
                'amount_xof' => $this->amountDue(), // null : rien à payer en ligne
                'is_paid' => $this->hasConfirmedPayment(),
            ] : null,
            'suspension_reason' => $this->suspension_reason,
            'refusal_reason' => $this->refusal_reason, // motif d'un refus (statut refused) ou d'un renouvellement clos par l'OIC
            'verification_url' => $this->verificationUrl(),
            'payment' => $payment ? new PaymentResource($payment->setRelation('payable', $this->resource)) : null,
            'actions' => CardAbilities::for($request->user(), $this->resource),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
