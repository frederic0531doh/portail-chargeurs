<?php

namespace App\Http\Resources\V1;

use App\Models\Organization;
use App\Support\Organization\OrganizationAbilities;
use Illuminate\Http\Request;

/** @mixin Organization */
class OrganizationDetailResource extends OrganizationResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $role = $request->user()->organizationRole($this->resource);

        return [
            ...parent::toArray($request),
            'role' => $role?->value,
            'role_label' => $role?->label(),
            'actions' => OrganizationAbilities::for($request->user(), $this->resource),
        ];
    }
}
