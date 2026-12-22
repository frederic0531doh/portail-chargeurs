<?php

namespace App\Policies;

use App\Enums\FieldRequestStatus;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Models\FieldRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Droits sur une demande de terrain, sans le statut : une action impossible au statut actuel donne 409, pas 403. Pour
 * afficher un bouton, App\Support\Field\FieldAbilities (chargeur) ajoute le statut. Un seul rôle d'agent
 * (`field_officer`) pour les quatre services.
 */
class FieldRequestPolicy extends OrganizationOwnedPolicy
{
    protected function staffRoles(): array
    {
        return [StaffRole::FieldOfficer];
    }

    /** Files des agents. */
    public function viewAny(User $user): bool
    {
        return $this->officer($user);
    }

    // --- Chargeur ---

    /** Modifier un brouillon : tout membre, sauf structure suspendue. */
    public function update(User $user, FieldRequest $request): Response
    {
        return Gate::forUser($user)->inspect('draft', $request->organization);
    }

    /** Envoyer à l'OIC : titulaire ou gestionnaire, structure vérifiée. */
    public function submit(User $user, FieldRequest $request): Response
    {
        return Gate::forUser($user)->inspect('submit', $request->organization);
    }

    public function pay(User $user, FieldRequest $request): Response
    {
        return Gate::forUser($user)->inspect('submit', $request->organization);
    }

    /** Un brouillon : tout membre. Une demande envoyée : titulaire ou gestionnaire. Jamais pendant une suspension. */
    public function cancel(User $user, FieldRequest $request): Response
    {
        $role = $user->isShipper() ? $user->organizationRole($request->organization) : null;

        return match (true) {
            $role === null => Response::denyAsNotFound(),
            $request->organization->verification_status === VerificationStatus::Suspended => Response::deny(),
            $request->status === FieldRequestStatus::Draft, $role !== OrganizationRole::Agent => Response::allow(),
            default => Response::deny(),
        };
    }

    // --- Agents de l'OIC ---

    public function take(User $user, FieldRequest $request): bool
    {
        return $this->officer($user);
    }

    public function assign(User $user, FieldRequest $request): bool
    {
        return $this->officer($user);
    }

    public function confirm(User $user, FieldRequest $request): bool
    {
        return $this->officer($user);
    }

    public function reject(User $user, FieldRequest $request): bool
    {
        return $this->officer($user);
    }

    /** Déclarer la prestation réalisée (parc, entrepôt, transit). */
    public function complete(User $user, FieldRequest $request): bool
    {
        return $this->officer($user);
    }

    /** Lots et sorties fractionnées de l'entrepôt. */
    public function manageLots(User $user, FieldRequest $request): bool
    {
        return $this->officer($user);
    }

    /** Mission d'escorte : équipe, départ, fin et rapport. */
    public function manageMission(User $user, FieldRequest $request): bool
    {
        return $this->officer($user);
    }

    private function officer(User $user): bool
    {
        return $user->hasStaffRole(...$this->staffRoles());
    }
}
