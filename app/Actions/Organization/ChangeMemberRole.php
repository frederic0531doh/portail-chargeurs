<?php

namespace App\Actions\Organization;

use App\Actions\Organization\Concerns\ManagesMembers;
use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Change le rôle d'un membre, y compris le sien tant qu'un autre titulaire actif reste. Effet immédiat. */
class ChangeMemberRole
{
    use ManagesMembers;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return ['role' => ['required', Rule::enum(OrganizationRole::class)]];
    }

    public function handle(Organization $organization, User $owner, User $member, OrganizationRole $role): void
    {
        Gate::forUser($owner)->authorize('manageMembers', $organization);

        DB::transaction(function () use ($organization, $owner, $member, $role) {
            $this->lockAs($owner, 'manageMembers', $organization);
            $membership = $this->membership($organization, $member);
            $from = $membership->role;

            if ($from === $role) {
                return;
            }

            if ($from === OrganizationRole::Owner) {
                $this->releaseOwner($organization, $member);
            }

            $membership->update(['role' => $role]);
            $organization->logActivity('organization.member_role_changed', [
                'member' => $member->uuid, 'from' => $from->value, 'to' => $role->value,
            ], $owner);
        });

        $owner->unsetRelation('organizations');
        $member->unsetRelation('organizations');
    }
}
