<?php

namespace App\Actions\Staff\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Chaque action relit les comptes sous verrou, dans sa transaction. Celui qui agit doit y être encore un super
 * administrateur actif, et ne peut ni se désactiver ni se retirer ce rôle : il en reste donc toujours un, même si deux
 * super administrateurs se retirent l'un l'autre au même moment.
 */
trait LocksStaff
{
    /** Verrous pris dans un ordre fixe : deux actions croisées s'attendent au lieu de se bloquer. */
    private function lock(User ...$users): void
    {
        $fresh = User::query()->whereKey(collect($users)->map->getKey()->unique()->all())->orderBy('id')->lockForUpdate()->get();

        foreach ($users as $user) {
            $user->setRawAttributes($fresh->findOrFail($user->getKey())->getAttributes(), true)->load('staffRoles');
        }
    }

    /** Verrouille les deux comptes, puis revérifie le droit avec leur état actuel. */
    private function lockAs(User $by, string $ability, User $agent): void
    {
        $this->lock($by, $agent);
        Gate::forUser($by)->authorize($ability, $agent);
    }
}
