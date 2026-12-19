<?php

namespace App\Actions\Organization;

use App\Actions\Organization\Concerns\JoinsOrganization;
use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Une personne connectée accepte l'invitation envoyée à l'adresse de son compte. Sans compte : RegisterInvitedMember. */
class AcceptInvitation
{
    use JoinsOrganization;

    public function handle(string $token, User $user): Organization
    {
        return DB::transaction(function () use ($token, $user) {
            $invitation = $this->lockInvitation($token);

            match (true) {
                $user->email !== $invitation->email => throw ActionRefused::because('invitation.wrong_account', status: 403),
                ! $user->is_active => throw new ActionRefused(403, 'auth.account_disabled', __('domain.account_disabled')),
                ! $user->isShipper() => throw new ActionRefused(403, 'auth.shipper_only', __('domain.shipper_only')),
                ! $user->hasVerifiedEmail() => throw new ActionRefused(403, 'auth.unverified', __('domain.email_unverified')),
                default => null,
            };

            return $this->join($invitation, $user);
        });
    }
}
