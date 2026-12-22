<?php

namespace App\Actions\Notice\Concerns;

use App\Models\Notice;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/** Publication d'un avis, relue sous verrou : sans effet s'il est déjà dans cet état. */
trait SetsNoticePublication
{
    /**
     * @param  Closure(Notice): void|null  $check  contrôle sur la ligne verrouillée, avant le changement
     * @return bool faux si rien n'a changé
     */
    private function setPublication(Notice $notice, bool $published, User $by, ?Closure $check = null): bool
    {
        return DB::transaction(function () use ($notice, $published, $by, $check) {
            $fresh = Notice::query()->lockForUpdate()->findOrFail($notice->getKey());
            $notice->setRawAttributes($fresh->getAttributes(), true);

            if ($notice->is_published === $published) {
                return false;
            }

            if ($check) {
                $check($notice);
            }

            $notice->forceFill(['is_published' => $published]);

            if ($published && $notice->published_at === null) {
                $notice->forceFill(['published_at' => now()]); // première publication seulement
            }

            $notice->save();
            $notice->logActivity($published ? 'notice.published' : 'notice.unpublished', [
                'from' => $published ? 'unpublished' : 'published',
                'to' => $published ? 'published' : 'unpublished',
            ], $by);

            return true;
        });
    }
}
