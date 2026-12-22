<?php

namespace App\Actions\Field\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Chaque action relit la demande (ou le parc, le lot, la mission) sous verrou, dans sa transaction : de deux actions
 * simultanées, une seule passe. Ordre de verrouillage : la demande, puis ses paiements, son parc, ses lots, sa mission.
 */
trait LocksField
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

    /** Le motif est contrôlé ici aussi : il est obligatoire sur tous les canaux. */
    private function validReason(string $reason): string
    {
        return Validator::make(['reason' => trim($reason)], ['reason' => ['required', 'string', 'max:2000']])->validate()['reason'];
    }
}
