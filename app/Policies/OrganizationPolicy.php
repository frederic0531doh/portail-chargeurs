<?php

namespace App\Policies;

use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Un chargeur étranger à la structure reçoit 404 : son existence n'est pas révélée. */
class OrganizationPolicy
{
    public function view(User $user, Organization $organization): Response
    {
        return $user->hasStaffRole(StaffRole::AccountOfficer)
            ? Response::allow()
            : $this->member($user, $organization, fn () => true);
    }

    /** Gérer les membres et les pièces de la structure. */
    public function manageMembers(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn (OrganizationRole $role) => $role === OrganizationRole::Owner);
    }

    /** Corriger et renvoyer une structure refusée. */
    public function resubmit(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn (OrganizationRole $role) => $role->canSubmit());
    }

    /** Préparer des brouillons : permis avant la vérification, pas pendant une suspension. */
    public function draft(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn () => $organization->verification_status !== VerificationStatus::Suspended);
    }

    /** Soumettre, émettre, publier, payer. */
    public function submit(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn (OrganizationRole $role) => $role->canSubmit()
            && $organization->isVerified() && $user->hasVerifiedEmail());
    }

    /** Voir les coordonnées des parties dans la Bourse de Fret. */
    public function viewFreightContacts(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn () => $organization->isVerified());
    }

    /** Vérifier, refuser, suspendre, réactiver. */
    public function review(User $user, Organization $organization): bool
    {
        return $user->hasStaffRole(StaffRole::AccountOfficer);
    }

    /** @param  callable(OrganizationRole): bool  $allows */
    private function member(User $user, Organization $organization, callable $allows): Response
    {
        $role = $user->isShipper() ? $user->organizationRole($organization) : null;

        return match (true) {
            $role === null => Response::denyAsNotFound(),
            $allows($role) => Response::allow(),
            default => Response::deny(),
        };
    }
}
