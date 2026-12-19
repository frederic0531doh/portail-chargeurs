<?php

namespace App\Models\Concerns;

use App\Models\ActivityLog;
use App\Models\User;

/** Journal d'activité maison (`activity_logs`). */
trait LogsActivity
{
    /**
     * Ne jamais passer de donnée personnelle dans `$changes` : noms de champs, statuts et rôles seulement.
     *
     * @param  array<string, mixed>  $changes
     */
    public function logActivity(string $action, array $changes = [], ?User $by = null): ActivityLog
    {
        return ActivityLog::record($action, $this, $changes, $by);
    }
}
