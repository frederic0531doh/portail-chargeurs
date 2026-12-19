<?php

namespace App\Http\Resources\V1;

use App\Models\OrganizationInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Invitation lue par un titulaire : ni lien, ni indication qu'un compte existe à cette adresse.
 *
 * @mixin OrganizationInvitation
 */
class OrganizationInvitationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $status = $this->status();

        return [
            'uuid' => $this->uuid,
            'email' => $this->email,
            'role' => $this->role->value,
            'role_label' => $this->role->label(),
            'status' => $status->value,
            'status_label' => $status->label(),
            'expires_at' => $this->expires_at->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
