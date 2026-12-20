<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Models\Convoy;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Droits sur un convoi, sans le statut : une action impossible au statut actuel donne 409, pas 403. Pour afficher un
 * bouton, App\Support\Convoy\ConvoyAbilities ajoute le statut. Création : `submit` sur la structure (OrganizationPolicy).
 */
class ConvoyPolicy extends OrganizationOwnedPolicy
{
    protected function staffRoles(): array
    {
        return [StaffRole::FleetSupervisor];
    }

    /** Liste des agents : carte de suivi de tous les convois. */
    public function viewAny(User $user): bool
    {
        return $user->hasStaffRole(...$this->staffRoles());
    }

    /** Départ, arrivée, annulation : titulaire ou gestionnaire, même pendant une nouvelle vérification de la structure. */
    public function track(User $user, Convoy $convoy): Response
    {
        return $this->manager($user, $convoy);
    }

    /** Lien de suivi temporaire, montré à un tiers : titulaire ou gestionnaire. */
    public function share(User $user, Convoy $convoy): Response
    {
        return $this->manager($user, $convoy);
    }

    private function manager(User $user, Convoy $convoy): Response
    {
        $role = $user->isShipper() ? $user->organizationRole($convoy->organization) : null;

        return match (true) {
            $role === null => Response::denyAsNotFound(),
            $convoy->organization->verification_status === VerificationStatus::Suspended => Response::deny(),
            default => $role->canSubmit() ? Response::allow() : Response::deny(),
        };
    }
}
