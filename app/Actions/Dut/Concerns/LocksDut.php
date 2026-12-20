<?php

namespace App\Actions\Dut\Concerns;

use App\Models\DutDocument;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Chaque action relit le DUT sous verrou, dans sa transaction : de deux actions simultanées, une seule passe. */
trait LocksDut
{
    private function lock(DutDocument $dut): DutDocument
    {
        $fresh = DutDocument::query()->lockForUpdate()->findOrFail($dut->getKey());
        $dut->setRawAttributes($fresh->getAttributes(), true);

        return $dut->unsetRelations();
    }

    /** Verrouille, puis vérifie le droit avec le compte, le rôle et la structure actuels : ils ont pu changer entre-temps. */
    private function lockAs(User $user, string $ability, DutDocument $dut): DutDocument
    {
        $this->lock($dut);
        Gate::forUser($user->fresh())->authorize($ability, $dut);

        return $dut;
    }
}
