<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\Service;
use App\Models\User;

/**
 * Fiches services dans l'administration : `editor` et `super_admin`, comme la porte `admin.services`. La lecture
 * publique des fiches publiées ne passe pas par cette policy.
 */
class ServicePolicy
{
    /** Lister les 12 fiches, publiées ou non. */
    public function viewAny(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    /** Textes, étapes, pièces, questions et documents liés. Sans fiche : questions générales. */
    public function update(User $user, ?Service $service = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    /** Publier ou dépublier une fiche ou une question. */
    public function publish(User $user, ?Service $service = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    /** Ordre des fiches ou des questions. */
    public function reorder(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }
}
