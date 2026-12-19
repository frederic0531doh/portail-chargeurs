<?php

namespace App\Policies;

use App\Enums\BscStatus;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Models\BscRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Droits sur un BSC, sans le statut : une action impossible au statut actuel donne 409, pas 403. Pour afficher un
 * bouton, App\Support\Bsc\BscAbilities (chargeur) et App\Support\Admin\RecordAction (agent) ajoutent le statut.
 */
class BscRequestPolicy extends OrganizationOwnedPolicy
{
    protected function staffRoles(): array
    {
        return [StaffRole::BscOfficer];
    }

    /** File d'instruction des agents. */
    public function viewAny(User $user): bool
    {
        return $this->officer($user);
    }

    // --- Chargeur ---

    /** Modifier les informations et les pièces : tout membre, sauf structure suspendue. */
    public function update(User $user, BscRequest $bsc): Response
    {
        return Gate::forUser($user)->inspect('draft', $bsc->organization);
    }

    /** Refaire une demande refusée : même droit que la création d'un brouillon. */
    public function duplicate(User $user, BscRequest $bsc): Response
    {
        return Gate::forUser($user)->inspect('draft', $bsc->organization);
    }

    /** Envoyer à l'OIC : titulaire ou gestionnaire, structure vérifiée. */
    public function submit(User $user, BscRequest $bsc): Response
    {
        return Gate::forUser($user)->inspect('submit', $bsc->organization);
    }

    public function pay(User $user, BscRequest $bsc): Response
    {
        return Gate::forUser($user)->inspect('submit', $bsc->organization);
    }

    /** Un brouillon : tout membre. Un dossier déjà envoyé : titulaire ou gestionnaire. */
    public function cancel(User $user, BscRequest $bsc): Response
    {
        $role = $user->isShipper() ? $user->organizationRole($bsc->organization) : null;

        return match (true) {
            $role === null => Response::denyAsNotFound(),
            $bsc->organization->verification_status === VerificationStatus::Suspended => Response::deny(),
            $bsc->status === BscStatus::Draft, $role !== OrganizationRole::Agent => Response::allow(),
            default => Response::deny(),
        };
    }

    // --- Agents de l'OIC ---

    /** Prendre en charge un dossier soumis. */
    public function take(User $user, BscRequest $bsc): bool
    {
        return $this->officer($user);
    }

    /** Confier le dossier à un autre instructeur. */
    public function assign(User $user, BscRequest $bsc): bool
    {
        return $this->officer($user);
    }

    public function requestComplement(User $user, BscRequest $bsc): bool
    {
        return $this->officer($user);
    }

    public function validate(User $user, BscRequest $bsc): bool
    {
        return $this->officer($user);
    }

    /** Corriger les frais d'un dossier qui attend son paiement. */
    public function correctFees(User $user, BscRequest $bsc): bool
    {
        return $this->officer($user);
    }

    public function reject(User $user, BscRequest $bsc): bool
    {
        return $this->officer($user);
    }

    /** Relancer la préparation du PDF ou la transmission au GUCE. */
    public function retryDelivery(User $user, BscRequest $bsc): bool
    {
        return $this->officer($user);
    }

    private function officer(User $user): bool
    {
        return $user->hasStaffRole(...$this->staffRoles());
    }
}
