<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\Document;
use App\Models\User;

/**
 * Documents à télécharger dans l'administration : `editor` et `super_admin` actifs (User::hasStaffRole()). Le
 * téléchargement public d'un document publié (route `documents.download`) ne passe pas par cette policy.
 */
class DocumentPolicy
{
    /** Lister les documents, publiés ou non, et lire leur fichier dans l'administration. */
    public function viewAny(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    public function create(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    /** Modifier les textes, le type, la fiche, ou remplacer le fichier. */
    public function update(User $user, ?Document $document = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    /** Publier ou retirer de la publication. */
    public function publish(User $user, ?Document $document = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    public function delete(User $user, ?Document $document = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }
}
