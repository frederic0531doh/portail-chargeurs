<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\ObservatoryPublication;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Publications de l'Observatoire. Écriture : `editor` et `super_admin` actifs. Lecture (`view`) : règle de
 * ObservatoryPublication::isVisibleTo() — publiques pour tous, réservées aux chargeurs connectés ; 404 sinon.
 */
class ObservatoryPublicationPolicy
{
    /** Liste de l'administration, publications non publiées et retirées comprises. */
    public function viewAny(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    /** Lire la fiche et télécharger le fichier. */
    public function view(?User $user, ObservatoryPublication $publication): Response
    {
        return $publication->isVisibleTo($user) || $user?->hasStaffRole(StaffRole::Editor)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    /** Modifier les textes, le type, la visibilité, ou remplacer le fichier. */
    public function update(User $user, ?ObservatoryPublication $publication = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    public function publish(User $user, ?ObservatoryPublication $publication = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    public function delete(User $user, ?ObservatoryPublication $publication = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    /** Rétablir une publication retirée (elle revient non publiée). */
    public function restore(User $user, ?ObservatoryPublication $publication = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }
}
