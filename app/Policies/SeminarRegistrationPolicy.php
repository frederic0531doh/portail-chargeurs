<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\Organization;
use App\Models\SeminarRegistration;
use App\Models\User;
use App\Policies\Concerns\ChecksFreightMembership;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Inscriptions aux séminaires, sans le statut : une action impossible au statut actuel donne 409, pas 403.
 * Consultation (`view`) : tout membre de la structure, et les agents `training_officer` et `super_admin`.
 * Pour afficher un bouton, App\Support\Seminar\RegistrationAbilities ajoute l'état de l'inscription.
 */
class SeminarRegistrationPolicy extends OrganizationOwnedPolicy
{
    use ChecksFreightMembership;

    protected function staffRoles(): array
    {
        return [StaffRole::TrainingOfficer];
    }

    /** Liste de l'administration. */
    public function viewAny(User $user): bool
    {
        return $this->officer($user);
    }

    // --- Chargeur ---

    /** Inscrire un participant : titulaire ou gestionnaire, structure vérifiée, e-mail vérifié. */
    public function create(User $user, Organization $organization): Response
    {
        return Gate::forUser($user)->inspect('submit', $organization);
    }

    /** Annuler : titulaire ou gestionnaire, sauf structure suspendue. */
    public function cancel(User $user, SeminarRegistration $registration): Response
    {
        return $this->manager($user, $registration->organization);
    }

    public function pay(User $user, SeminarRegistration $registration): Response
    {
        return Gate::forUser($user)->inspect('submit', $registration->organization);
    }

    /** Attestation : tout membre de la structure, et les agents de la formation. */
    public function downloadCertificate(User $user, SeminarRegistration $registration): Response
    {
        return $this->view($user, $registration);
    }

    // --- Agents de l'OIC ---

    public function confirm(User $user, SeminarRegistration $registration): bool
    {
        return $this->officer($user);
    }

    public function refuse(User $user, SeminarRegistration $registration): bool
    {
        return $this->officer($user);
    }

    public function regenerateCertificate(User $user, SeminarRegistration $registration): bool
    {
        return $this->officer($user);
    }

    private function officer(User $user): bool
    {
        return $user->hasStaffRole(...$this->staffRoles());
    }
}
