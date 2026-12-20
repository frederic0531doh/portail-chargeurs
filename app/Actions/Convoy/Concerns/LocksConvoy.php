<?php

namespace App\Actions\Convoy\Concerns;

use App\Models\Convoy;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Chaque action relit le convoi sous verrou, dans sa transaction : de deux actions simultanées, une seule passe. */
trait LocksConvoy
{
    private function lock(Convoy $convoy): Convoy
    {
        $fresh = Convoy::query()->lockForUpdate()->findOrFail($convoy->getKey());
        $convoy->setRawAttributes($fresh->getAttributes(), true);

        return $convoy->unsetRelations();
    }

    /** Verrouille, puis vérifie le droit avec le compte, le rôle et la structure actuels : ils ont pu changer entre-temps. */
    private function lockAs(User $user, string $ability, Convoy $convoy): Convoy
    {
        $this->lock($convoy);
        Gate::forUser($user->fresh())->authorize($ability, $convoy);

        return $convoy;
    }
}
