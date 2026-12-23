<?php

namespace App\Http\Resources\V1;

use App\Models\SeminarSession;
use App\Models\User;
use App\Support\Seminar\RegistrationAbilities;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SeminarSession */
class SeminarSessionResource extends JsonResource
{
    /** Lecteur des routes sans jeton obligatoire : chargeur du jeton envoyé, ou null. */
    public static function reader(Request $request): ?User
    {
        $user = $request->user('sanctum');

        return $user instanceof User && $user->tokenCan('shipper') ? $user : null;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = self::reader($request);

        return [
            'uuid' => $this->uuid,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'title' => $this->t('title'),
            'description' => $this->t('description'),
            'city' => $this->city,
            'venue' => $this->venue,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'capacity' => $this->capacity, // null : places non comptées
            'seats_left' => $this->seatsLeft(),
            'fee_xof' => $this->fee(), // null : rien à payer en ligne ([à fournir])
            'is_cancelled' => $this->isCancelled(),
            'cancellation_reason' => $this->cancellation_reason,
            'registration_open' => $this->acceptsRegistrations() && $this->seatsLeft() !== 0,
            'cancellation_deadline' => $this->cancellationDeadline()?->toIso8601String(),
            'actions' => ['can_register' => RegistrationAbilities::canRegister($user, $user?->currentOrganization(), $this->resource)],
        ];
    }
}
