<?php

namespace App\Actions\Organization;

use App\Actions\Organization\Concerns\SendsInvitation;
use App\Exceptions\ActionRefused;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Nouveau lien et nouvelle durée, même pour une invitation expirée. Le lien précédent ne fonctionne plus. */
class ResendInvitation
{
    use SendsInvitation;

    public function handle(OrganizationInvitation $invitation, User $owner): OrganizationInvitation
    {
        $organization = $invitation->organization;
        Gate::forUser($owner)->authorize('manageMembers', $organization);

        return DB::transaction(function () use ($invitation, $organization, $owner) {
            $this->lockAs($owner, 'manageMembers', $organization);
            $current = $organization->invitations()->unanswered()->find($invitation->getKey())
                ?? throw ActionRefused::because('organization.invitation_closed');

            // Celui qui renvoie répond de l'invitation : elle est annulée s'il perd son rôle de titulaire.
            $current->forceFill(['invited_by' => $owner->getKey()])->setRelation('organization', $organization);
            $this->send($current);
            $organization->logActivity('organization.invitation_resent', ['role' => $current->role->value], $owner);

            return $current;
        });
    }
}
