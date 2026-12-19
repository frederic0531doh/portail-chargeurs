<?php

namespace App\Actions\Organization\Concerns;

use App\Actions\Account\RevokeAccess;
use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;

/** Règles communes au changement de rôle, au retrait et au départ. La structure est déjà verrouillée. */
trait ManagesMembers
{
    use LocksOrganization;

    private function membership(Organization $organization, User $member): OrganizationUser
    {
        return OrganizationUser::query()->whereNotNull('accepted_at')
            ->where(['organization_id' => $organization->getKey(), 'user_id' => $member->getKey()])->firstOrFail();
    }

    /** Avant qu'un titulaire perde son rôle : un autre reste, et ses invitations en cours ne lui survivent pas. */
    private function releaseOwner(Organization $organization, User $owner): void
    {
        if (! $organization->hasOtherActiveOwner($owner)) {
            throw ActionRefused::because('organization.last_owner');
        }

        $organization->invitations()->unanswered()->where('invited_by', $owner->getKey())
            ->update(['cancelled_at' => now(), 'token_hash' => null]);
    }

    /** Sans structure, le compte n'a plus rien à consulter : toutes ses connexions sont fermées. */
    private function closeAccessWithoutOrganization(User $user): bool
    {
        if ($user->unsetRelation('organizations')->organizations()->exists()) {
            return false;
        }

        $user->devices()->delete();
        app(RevokeAccess::class)->handle($user);

        return true;
    }
}
