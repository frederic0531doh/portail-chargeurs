<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\Notice;
use App\Models\User;

/**
 * Avis et informations dans l'administration : `editor` et `super_admin` actifs (User::hasStaffRole()). La lecture
 * publique des avis en cours (Notice::current()) ne passe pas par cette policy.
 */
class NoticePolicy
{
    /** Lister les avis, publiés ou non. */
    public function viewAny(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    public function create(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    public function update(User $user, ?Notice $notice = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    /** Publier ou retirer de la publication. */
    public function publish(User $user, ?Notice $notice = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    public function delete(User $user, ?Notice $notice = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    /** Envoyer en notification push. L'état de l'avis (publié, non échu, pas encore envoyé) est contrôlé par l'action. */
    public function sendPush(User $user, ?Notice $notice = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }
}
