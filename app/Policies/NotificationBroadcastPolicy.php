<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\NotificationBroadcast;
use App\Models\User;

/** Envois ciblés de l'OIC (`/admin/notifications`) : agents `editor` et `super_admin` actifs. */
class NotificationBroadcastPolicy
{
    /** Historique des envois. */
    public function viewAny(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    public function view(User $user, NotificationBroadcast $broadcast): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    public function create(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }
}
