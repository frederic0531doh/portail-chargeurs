<?php

namespace App\Actions\Organization;

use App\Actions\Organization\Concerns\ManagesMembers;
use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Départ volontaire, avec les mêmes effets qu'un retrait. Le dernier titulaire actif ne peut pas partir. */
class LeaveOrganization
{
    use ManagesMembers;

    /** @return bool vrai si toutes les connexions du compte ont été fermées : le web termine alors la session courante */
    public function handle(Organization $organization, User $user): bool
    {
        Gate::forUser($user)->authorize('leave', $organization);

        return DB::transaction(function () use ($organization, $user) {
            $this->lockAs($user, 'leave', $organization);
            $membership = $this->membership($organization, $user);

            if ($membership->role === OrganizationRole::Owner) {
                $this->releaseOwner($organization, $user);
            }

            $membership->delete();
            $organization->logActivity('organization.member_left', ['member' => $user->uuid, 'role' => $membership->role->value], $user);

            return $this->closeAccessWithoutOrganization($user);
        });
    }
}
