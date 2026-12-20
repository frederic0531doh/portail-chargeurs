<?php

namespace App\Policies;

use App\Enums\DutStatus;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Models\DutDocument;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Droits sur un DUT, sans le statut : une action impossible au statut actuel donne 409, pas 403. Pour afficher un
 * bouton, App\Support\Dut\DutAbilities (chargeur) et App\Support\Admin\RecordAction (agent) ajoutent le statut.
 */
class DutDocumentPolicy extends OrganizationOwnedPolicy
{
    protected function staffRoles(): array
    {
        return [StaffRole::DutOfficer];
    }

    /** Liste des agents. */
    public function viewAny(User $user): bool
    {
        return $this->officer($user);
    }

    // --- Chargeur ---

    /** Modifier un brouillon : tout membre, sauf structure suspendue. */
    public function update(User $user, DutDocument $dut): Response
    {
        return Gate::forUser($user)->inspect('draft', $dut->organization);
    }

    /** Émettre : titulaire ou gestionnaire, structure vérifiée. */
    public function issue(User $user, DutDocument $dut): Response
    {
        return Gate::forUser($user)->inspect('submit', $dut->organization);
    }

    /** Enregistrer le départ et l'arrivée : titulaire ou gestionnaire, même pendant une nouvelle vérification. */
    public function track(User $user, DutDocument $dut): Response
    {
        return $this->member($user, $dut, fn (OrganizationRole $role) => $role->canSubmit());
    }

    /** Un brouillon : tout membre. Un DUT émis : titulaire ou gestionnaire. */
    public function cancel(User $user, DutDocument $dut): Response
    {
        return $this->member($user, $dut, fn (OrganizationRole $role) => $dut->status === DutStatus::Draft || $role->canSubmit());
    }

    // --- Agents de l'OIC ---

    /** Annuler un DUT émis, à la demande du chargeur. */
    public function cancelOnRequest(User $user, DutDocument $dut): bool
    {
        return $this->officer($user);
    }

    /** Relancer la préparation du PDF. */
    public function retryPdf(User $user, DutDocument $dut): bool
    {
        return $this->officer($user);
    }

    /** @param  callable(OrganizationRole): bool  $allows */
    private function member(User $user, DutDocument $dut, callable $allows): Response
    {
        $role = $user->isShipper() ? $user->organizationRole($dut->organization) : null;

        return match (true) {
            $role === null => Response::denyAsNotFound(),
            $dut->organization->verification_status === VerificationStatus::Suspended => Response::deny(),
            default => $allows($role) ? Response::allow() : Response::deny(),
        };
    }

    private function officer(User $user): bool
    {
        return $user->hasStaffRole(...$this->staffRoles());
    }
}
