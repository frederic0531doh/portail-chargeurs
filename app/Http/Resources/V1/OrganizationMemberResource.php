<?php

namespace App\Http\Resources\V1;

use App\Enums\OrganizationRole;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Membre lu par un titulaire, depuis `Organization::members()`.
 *
 * @mixin User
 */
class OrganizationMemberResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $isSelf = $request->user()->is($this->resource);
        $lastOwner = $this->membership->role === OrganizationRole::Owner
            && ! $request->user()->currentOrganization()->hasOtherActiveOwner($this->resource);

        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->membership->role->value,
            'role_label' => $this->membership->role->label(),
            'is_self' => $isSelf,
            'joined_at' => $this->membership->accepted_at->toIso8601String(),
            'actions' => ['can_change_role' => ! $lastOwner, 'can_remove' => ! $isSelf && ! $lastOwner],
        ];
    }
}
