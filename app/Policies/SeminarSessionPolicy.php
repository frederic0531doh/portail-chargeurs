<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\SeminarSession;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Sessions de formation : agents `training_officer` et `super_admin` actifs (User::hasStaffRole()). L'état de la
 * session (publiée, annulée, commencée) est contrôlé par chaque action : 409, pas 403.
 */
class SeminarSessionPolicy
{
    /** Liste de l'administration, sessions non publiées comprises. */
    public function viewAny(User $user): bool
    {
        return $this->officer($user);
    }

    /** Une session publiée est lisible par tous ; une autre, par les agents seulement (404 sinon). */
    public function view(?User $user, SeminarSession $session): Response
    {
        return ($session->is_published && ! $session->trashed()) || ($user && $this->officer($user))
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $this->officer($user);
    }

    public function update(User $user, ?SeminarSession $session = null): bool
    {
        return $this->officer($user);
    }

    /** Publier ou retirer du calendrier. */
    public function publish(User $user, ?SeminarSession $session = null): bool
    {
        return $this->officer($user);
    }

    public function cancel(User $user, ?SeminarSession $session = null): bool
    {
        return $this->officer($user);
    }

    /** Supprimer une session créée par erreur (jamais publiée, sans inscription : contrôlé par l'action). */
    public function delete(User $user, ?SeminarSession $session = null): bool
    {
        return $this->officer($user);
    }

    /** Saisir la présence des participants. */
    public function recordAttendance(User $user, ?SeminarSession $session = null): bool
    {
        return $this->officer($user);
    }

    /** Exporter les inscriptions (CSV, avec les coordonnées des participants). */
    public function export(User $user, ?SeminarSession $session = null): bool
    {
        return $this->officer($user);
    }

    private function officer(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::TrainingOfficer);
    }
}
