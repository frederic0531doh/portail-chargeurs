<?php

namespace App\Actions\Freight\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Chaque action relit l'offre, la proposition ou les camions sous verrou, dans sa transaction : de deux actions
 * simultanées, une seule passe. Une décision sur une proposition verrouille l'offre d'abord, la proposition ensuite.
 */
trait LocksFreight
{
    /**
     * @template TModel of Model
     *
     * @param  TModel  $record
     * @return TModel
     */
    private function lock(Model $record): Model
    {
        $fresh = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
        $record->setRawAttributes($fresh->getAttributes(), true);

        return $record->unsetRelations();
    }

    /**
     * Verrouille, puis vérifie le droit avec le compte, le rôle et la structure actuels : ils ont pu changer entre-temps.
     *
     * @template TModel of Model
     *
     * @param  TModel  $record
     * @return TModel
     */
    private function lockAs(User $user, string $ability, Model $record): Model
    {
        $this->lock($record);
        Gate::forUser($user->fresh())->authorize($ability, $record);

        return $record;
    }
}
