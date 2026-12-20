<?php

namespace App\Http\Resources\V1;

use App\Models\Organization;
use Illuminate\Http\Request;

/**
 * Structure de la personne connectée, lue par User::organizations() : elle porte son rôle.
 *
 * @mixin Organization
 */
class OrganizationMembershipResource extends OrganizationResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'role' => $this->membership->role->value,
            'role_label' => $this->membership->role->label(),
            'is_active' => $request->user()->currentOrganization()->is($this->resource),
        ];
    }
}
