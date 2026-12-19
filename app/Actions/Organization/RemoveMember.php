<?php

namespace App\Actions\Organization;

use App\Actions\Organization\Concerns\ManagesMembers;
use App\Enums\OrganizationRole;
use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Organization\MemberRemoved;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Retire un membre : il perd aussitôt l'accès à la structure. Ses dossiers restent, avec leur auteur. Ses autres
 * structures ne sont pas touchées ; s'il n'en a plus, toutes ses connexions sont fermées.
 */
class RemoveMember
{
    use ManagesMembers;

    public function handle(Organization $organization, User $owner, User $member): void
    {
        Gate::forUser($owner)->authorize('manageMembers', $organization);

        DB::transaction(function () use ($organization, $owner, $member) {
            $this->lockAs($owner, 'manageMembers', $organization);

            if ($owner->is($member)) {
                throw ActionRefused::because('organization.own_membership');
            }

            $membership = $this->membership($organization, $member);

            if ($membership->role === OrganizationRole::Owner) {
                $this->releaseOwner($organization, $member);
            }

            $membership->delete();
            $organization->logActivity('organization.member_removed', ['member' => $member->uuid, 'role' => $membership->role->value], $owner);
            $this->closeAccessWithoutOrganization($member);
            $member->notify(new MemberRemoved($organization->legal_name));
        });
    }
}
