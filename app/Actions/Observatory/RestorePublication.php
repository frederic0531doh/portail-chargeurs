<?php

namespace App\Actions\Observatory;

use App\Models\ObservatoryPublication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Rétablit une publication retirée (`deleted_at`), **non publiée** : l'éditeur la republie explicitement, rien ne
 * réapparaît seul. Sans effet si elle n'est pas retirée.
 */
class RestorePublication
{
    /** @return bool faux si la publication n'était pas retirée */
    public function handle(ObservatoryPublication $publication, User $by): bool
    {
        Gate::forUser($by)->authorize('restore', $publication);

        return DB::transaction(function () use ($publication, $by) {
            $fresh = ObservatoryPublication::query()->withTrashed()->lockForUpdate()->findOrFail($publication->getKey());
            $publication->setRawAttributes($fresh->getAttributes(), true);

            if (! $publication->trashed()) {
                return false;
            }

            $wasPublished = (bool) $publication->is_published;
            $publication->forceFill(['is_published' => false])->restore();
            $publication->logActivity('observatory_publication.restored', ['was_published' => $wasPublished], $by);

            return true;
        });
    }
}
