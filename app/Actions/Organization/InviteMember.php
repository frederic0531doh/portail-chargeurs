<?php

namespace App\Actions\Organization;

use App\Actions\Organization\Concerns\SendsInvitation;
use App\Enums\OrganizationInvitationStatus;
use App\Enums\OrganizationRole;
use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Invite une adresse e-mail à rejoindre la structure. Le résultat est le même que l'adresse ait un compte ou non, ou
 * qu'elle soit celle d'un agent OIC : l'inviteur n'apprend rien. Ces cas sont traités à l'acceptation.
 */
class InviteMember
{
    use SendsInvitation;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(OrganizationRole::class)],
        ];
    }

    public function handle(Organization $organization, User $owner, string $email, OrganizationRole $role): OrganizationInvitation
    {
        Gate::forUser($owner)->authorize('manageMembers', $organization);
        $email = Str::lower(trim($email));
        Validator::make(['email' => $email, 'role' => $role->value], self::rules())->validate();

        return DB::transaction(function () use ($organization, $owner, $email, $role) {
            $this->lockAs($owner, 'manageMembers', $organization);

            if ($organization->members()->where('email', $email)->exists()) {
                throw ActionRefused::because('organization.already_member');
            }

            foreach ($organization->invitations()->unanswered()->where('email', $email)->get() as $previous) {
                if ($previous->status() === OrganizationInvitationStatus::Pending) {
                    throw ActionRefused::because('organization.invitation_exists');
                }

                $previous->forceFill(['cancelled_at' => now(), 'token_hash' => null])->save(); // expirée : remplacée
            }

            $invitation = (new OrganizationInvitation)->forceFill(['email' => $email, 'role' => $role, 'invited_by' => $owner->getKey()]);
            $invitation->organization()->associate($organization);
            $this->send($invitation);
            $organization->logActivity('organization.member_invited', ['role' => $role->value], $owner);

            return $invitation;
        });
    }
}
