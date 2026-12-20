<?php

namespace App\Models\Concerns;

use App\Models\ActivityLog;
use App\Models\User;

/** Journal d'activité maison (`activity_logs`). */
trait LogsActivity
{
    /**
     * Ne jamais passer de donnée personnelle dans `$changes` : noms de champs, statuts, rôles et
     * identifiants publics (`uuid`, référence) seulement.
     * Seul texte libre admis : `reason`, motif d'une réinitialisation d'accès, d'une désactivation
     * ou d'une réactivation (App\Actions\Staff), ou d'une correction de frais (App\Actions\Bsc\CorrectBscFees).
     *
     * @param  array<string, mixed>  $changes
     */
    public function logActivity(string $action, array $changes = [], ?User $by = null): ActivityLog
    {
        return ActivityLog::record($action, $this, $changes, $by);
    }
}
