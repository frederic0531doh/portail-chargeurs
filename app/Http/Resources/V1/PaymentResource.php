<?php

namespace App\Http\Resources\V1;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Support\PayableTypes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Payment */
class PaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'payable_type' => PayableTypes::nameOf($this->payable_type),
            'payable_uuid' => $this->payable?->uuid,
            'payable_reference' => $this->payable?->reference,
            'amount_xof' => $this->amount_xof,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'checkout_url' => $this->status === PaymentStatus::Pending ? $this->checkout_url : null,
            'receipt_ready' => $this->receipt_path !== null,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
