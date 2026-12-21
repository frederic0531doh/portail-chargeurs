<?php

namespace App\Policies\Concerns;

use App\Enums\OrganizationRole;
use App\Enums\VerificationStatus;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Droits d'un membre de structure dans la Bourse de Fret. Un compte étranger à la structure reçoit 404. */
trait ChecksFreightMembership
{
    /**
     * Titulaire ou gestionnaire, sauf structure suspendue (ou tout membre si `$anyRole`).
     *
     * @param  Response|null  $outsider  réponse pour un non-membre (404 par défaut)
     */
    private function manager(User $user, Organization $organization, bool $anyRole = false, ?Response $outsider = null): Response
    {
        $role = $user->isShipper() ? $user->organizationRole($organization) : null;

        return match (true) {
            $role === null => $outsider ?? Response::denyAsNotFound(),
            $organization->verification_status === VerificationStatus::Suspended => Response::deny(),
            $anyRole || $role !== OrganizationRole::Agent => Response::allow(),
            default => Response::deny(),
        };
    }

    private function isMember(User $user, ?int $organizationId): bool
    {
        return $user->isShipper() && $user->organizations->contains('id', $organizationId);
    }

    /** Chargeur rattaché à au moins une structure : peut consulter la place de marché. */
    private function hasOrganization(User $user): bool
    {
        return $user->isShipper() && $user->organizations->isNotEmpty();
    }
}
