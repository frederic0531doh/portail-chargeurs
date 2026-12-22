<?php

namespace App\Actions\Service\Concerns;

use App\Models\Faq;
use App\Models\Service;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/** Publication d'une fiche ou d'une question, relue sous verrou : sans effet si elle est déjà dans cet état. */
trait SetsPublication
{
    /**
     * @param  Closure(Service|Faq): void|null  $check  contrôle sur la ligne verrouillée, avant le changement
     * @return bool faux si rien n'a changé
     */
    private function setPublication(Service|Faq $model, bool $published, string $action, User $by, ?Closure $check = null): bool
    {
        return DB::transaction(function () use ($model, $published, $action, $by, $check) {
            $fresh = $model->newQuery()->lockForUpdate()->findOrFail($model->getKey());
            $model->setRawAttributes($fresh->getAttributes(), true);

            if ($model->is_published === $published) {
                return false;
            }

            if ($check) {
                $check($model);
            }

            $model->forceFill(['is_published' => $published])->save();
            $model->logActivity($action, [
                'from' => $published ? 'unpublished' : 'published',
                'to' => $published ? 'published' : 'unpublished',
            ], $by);

            return true;
        });
    }
}
