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

    /** En faire sa structure active, quel que soit son statut. */
    public function activate(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn () => true);
    }

    /** Lire la liste des membres, inviter, changer un rôle, retirer. */
    public function manageMembers(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn (OrganizationRole $role) => $role === OrganizationRole::Owner);
    }

    /** Quitter la structure. LeaveOrganization refuse le départ du dernier titulaire actif. */
    public function leave(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn () => true);
    }

    /** Modifier les coordonnées, sans nouvelle vérification. */
    public function updateContact(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn (OrganizationRole $role) => $role->canSubmit() && ! $this->suspended($organization));
    }

    /** Changer une information contrôlée : suspend les envois et les paiements, donc titulaire seulement. */
    public function changeIdentity(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn (OrganizationRole $role) => $role === OrganizationRole::Owner && ! $this->suspended($organization));
    }

    /** Lire les pièces de vérification, dont une pièce d'identité : pas un simple agent de la structure. */
    public function viewDocuments(User $user, Organization $organization): Response
    {
        return $user->hasStaffRole(StaffRole::AccountOfficer)
            ? Response::allow()
            : $this->member($user, $organization, fn (OrganizationRole $role) => $role->canSubmit());
    }

    /** Ajouter, remplacer ou retirer une pièce. */
    public function manageDocuments(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn (OrganizationRole $role) => $role->canSubmit() && ! $this->suspended($organization));
    }

    /** Corriger et renvoyer une structure refusée. */
    public function resubmit(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn (OrganizationRole $role) => $role->canSubmit());
    }

    /** Préparer des brouillons : permis avant la vérification, pas pendant une suspension. */
    public function draft(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn () => ! $this->suspended($organization));
    }

    /** Soumettre, émettre, publier, payer. */
    public function submit(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn (OrganizationRole $role) => $role->canSubmit()
            && $organization->isVerified() && $user->hasVerifiedEmail());
    }

    /** Enregistrer les véhicules de la structure : titulaire ou gestionnaire, sauf structure suspendue. */
    public function manageFleet(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn (OrganizationRole $role) => $role->canSubmit() && ! $this->suspended($organization));
    }

    /** Voir les coordonnées des parties dans la Bourse de Fret. */
    public function viewFreightContacts(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn () => $organization->isVerified());
    }

    /**
     * Proposer des camions dans la Bourse de Fret (répondre à une offre, publier des camions disponibles) : structure
     * transporteur (`portail.freight.carrier_profiles`), vérifiée, titulaire ou gestionnaire.
     */
    public function offerTransport(User $user, Organization $organization): Response
    {
        return $this->member($user, $organization, fn (OrganizationRole $role) => $role->canSubmit()
            && $organization->isVerified() && $user->hasVerifiedEmail()
            && in_array($organization->profile->value, (array) config('portail.freight.carrier_profiles'), true));
    }

    /** Vérifier, refuser, suspendre, réactiver. */
    public function review(User $user, Organization $organization): bool
    {
        return $user->hasStaffRole(StaffRole::AccountOfficer);
    }

    private function suspended(Organization $organization): bool
    {
        return $organization->verification_status === VerificationStatus::Suspended;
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
