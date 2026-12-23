<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\Organization;
use App\Models\ShipperCard;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Droits sur la carte du chargeur, sans le statut : une action impossible au statut actuel donne 409, pas 403.
 * Consultation (`view`) : tout membre de la structure, et les agents `account_officer` et `super_admin`.
 * Pour afficher un bouton, App\Support\ShipperCard\CardAbilities ajoute l'état de la carte.
 */
class ShipperCardPolicy extends OrganizationOwnedPolicy
{
    protected function staffRoles(): array
    {
        return [StaffRole::AccountOfficer];
    }

    /** Liste des agents. */
    public function viewAny(User $user): bool
    {
        return $this->officer($user);
    }

    // --- Chargeur : titulaire ou gestionnaire, structure vérifiée (OrganizationPolicy::submit) ---

    /** Première demande de carte pour la structure. */
    public function create(User $user, Organization $organization): Response
    {
        return Gate::forUser($user)->inspect('submit', $organization);
    }

    public function requestRenewal(User $user, ShipperCard $card): Response
    {
        return Gate::forUser($user)->inspect('submit', $card->organization);
    }

    public function pay(User $user, ShipperCard $card): Response
    {
        return Gate::forUser($user)->inspect('submit', $card->organization);
    }

    // --- Agents de l'OIC ---

    public function issue(User $user, ShipperCard $card): bool
    {
        return $this->officer($user);
    }

    public function renew(User $user, ShipperCard $card): bool
    {
        return $this->officer($user);
    }

    public function suspend(User $user, ShipperCard $card): bool
    {
        return $this->officer($user);
    }

    public function reactivate(User $user, ShipperCard $card): bool
    {
        return $this->officer($user);
    }

    public function regeneratePdf(User $user, ShipperCard $card): bool
    {
        return $this->officer($user);
    }

    /** Refuser une première demande (`pending → refused`), avec un motif. */
    public function refuse(User $user, ShipperCard $card): bool
    {
        return $this->officer($user);
    }

    /** Clore un renouvellement demandé, avec un motif. */
    public function closeRenewal(User $user, ShipperCard $card): bool
    {
        return $this->officer($user);
    }

    /** Créer et émettre la carte d'une structure venue au guichet, sans demande en ligne. */
    public function issueAtCounter(User $user, Organization $organization): bool
    {
        return $this->officer($user);
    }

    private function officer(User $user): bool
    {
        return $user->hasStaffRole(...$this->staffRoles());
    }
}
