<?php

namespace App\Actions\Observatory\Concerns;

use App\Models\ObservatoryPublication;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/** Publication relue sous verrou : sans effet si elle est déjà dans cet état. */
trait SetsPublication
{
    use LocksPublication;

    /**
     * @param  Closure(ObservatoryPublication): void|null  $check  contrôle sur la ligne verrouillée, avant le changement
     * @return bool faux si rien n'a changé
     */
    private function setPublication(ObservatoryPublication $publication, bool $published, User $by, ?Closure $check = null): bool
    {
        return DB::transaction(function () use ($publication, $published, $by, $check) {
            $this->lock($publication);

            if ($publication->is_published === $published) {
                return false;
            }

            if ($check) {
                $check($publication);
            }

            $publication->forceFill(['is_published' => $published]);

            if ($published && $publication->published_at === null) {
                $publication->forceFill(['published_at' => now()]);
            }

            $publication->save();
            $publication->logActivity($published ? 'observatory_publication.published' : 'observatory_publication.unpublished', [
                'from' => $published ? 'unpublished' : 'published',
                'to' => $published ? 'published' : 'unpublished',
            ], $by);

            return true;
        });
    }
}
