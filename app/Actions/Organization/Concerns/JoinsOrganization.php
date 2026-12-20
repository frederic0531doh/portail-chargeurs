<?php

namespace App\Actions\Organization\Concerns;

use App\Enums\OrganizationInvitationStatus;
use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationUser;
use App\Models\User;

trait JoinsOrganization
{
    use LocksOrganization;

    /** Relit l'invitation sous verrou : un lien ne sert qu'une fois, même ouvert deux fois en même temps. */
    private function lockInvitation(string $token): OrganizationInvitation
    {
        $found = OrganizationInvitation::findOpen($token) ?? throw $this->invalid();
        $organization = $this->lock($found->organization);
        $invitation = OrganizationInvitation::query()->lockForUpdate()
            ->where('token_hash', OrganizationInvitation::hashToken($token))->find($found->getKey());

        if ($invitation?->status() !== OrganizationInvitationStatus::Pending) {
            throw $this->invalid();
        }

        return $invitation->setRelation('organization', $organization);
    }

    /** La structure rejointe devient la structure active, sur tous les appareils. */
    private function join(OrganizationInvitation $invitation, User $user): Organization
    {
        $organization = $invitation->organization;
        $key = ['organization_id' => $organization->getKey(), 'user_id' => $user->getKey()];

        if (OrganizationUser::query()->where($key)->whereNotNull('accepted_at')->exists()) {
            throw ActionRefused::because('organization.already_member');
        }

        OrganizationUser::query()->updateOrCreate($key, [
            'role' => $invitation->role, 'invited_at' => $invitation->created_at, 'accepted_at' => now(),
        ]);
        $invitation->forceFill(['accepted_at' => now(), 'accepted_by' => $user->getKey(), 'token_hash' => null])->save();
        $user->unsetRelation('organizations')->forceFill(['current_organization_id' => $organization->getKey()])->save();
        $organization->logActivity('organization.member_joined', ['member' => $user->uuid, 'role' => $invitation->role->value], $user);

        return $organization;
    }

    private function invalid(): ActionRefused
    {
        return ActionRefused::because('invitation.invalid', status: 404);
    }
}
