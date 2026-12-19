<?php

namespace App\Http\Resources\V1;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Organization */
class OrganizationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'legal_name' => $this->legal_name,
            'profile' => $this->profile->value,
            'profile_label' => $this->profile->label(),
            'ncc' => $this->ncc,
            'rccm' => $this->rccm,
            'address' => $this->address,
            'city' => $this->city,
            'phone' => $this->phone,
            'email' => $this->email,
            'verification_status' => $this->verification_status->value,
            'verification_status_label' => $this->verification_status->label(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
        ];
    }
}
