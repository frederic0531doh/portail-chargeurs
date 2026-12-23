<?php

namespace App\Http\Resources\V1;

use App\Models\SeminarRegistration;
use App\Support\Seminar\RegistrationAbilities;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SeminarRegistration */
class SeminarRegistrationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $session = $this->session;
        $payment = $this->payments->sortByDesc('id')->first();

        return [
            'uuid' => $this->uuid,
            'reference' => $this->reference,
            'session' => [
                'uuid' => $session->uuid,
                'title' => $session->t('title'),
                'kind' => $session->kind->value,
                'city' => $session->city,
                'starts_at' => $session->starts_at?->toIso8601String(),
                'ends_at' => $session->ends_at?->toIso8601String(),
                'is_cancelled' => $session->isCancelled(),
            ],
            'organization' => ['uuid' => $this->organization->uuid, 'legal_name' => $this->organization->legal_name],
            'participant' => ['name' => $this->participant_name, 'email' => $this->participant_email, 'phone' => $this->participant_phone],
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'amount_xof' => $this->amount_xof, // null : rien à payer en ligne
            'is_paid' => $this->hasConfirmedPayment(),
            'payment' => $payment ? new PaymentResource($payment->setRelation('payable', $this->resource)) : null,
            'cancellation_reason' => $this->cancellation_reason,
            'cancellation_deadline' => $session->cancellationDeadline()?->toIso8601String(),
            'certificate_ready' => $this->hasCertificate(),
            'actions' => RegistrationAbilities::for($request->user(), $this->resource),
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'attended_at' => $this->attended_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
