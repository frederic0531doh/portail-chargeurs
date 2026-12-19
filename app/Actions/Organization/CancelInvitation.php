<?php

namespace App\Actions\Organization;

use App\Actions\Organization\Concerns\LocksOrganization;
use App\Exceptions\ActionRefused;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Annule une invitation sans réponse ; son lien ne fonctionne plus. La personne invitée n'est pas prévenue. */
class CancelInvitation
{
    use LocksOrganization;

    public function handle(OrganizationInvitation $invitation, User $owner): void
    {
        $organization = $invitation->organization;
        Gate::forUser($owner)->authorize('manageMembers', $organization);

        DB::transaction(function () use ($invitation, $organization, $owner) {
            $this->lockAs($owner, 'manageMembers', $organization);
            $current = $organization->invitations()->unanswered()->find($invitation->getKey())
                ?? throw ActionRefused::because('organization.invitation_closed');

            $current->forceFill(['cancelled_at' => now(), 'token_hash' => null])->save();
            $organization->logActivity('organization.invitation_cancelled', ['role' => $current->role->value], $owner);
        });
    }
}
