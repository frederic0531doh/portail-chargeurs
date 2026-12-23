<?php

namespace App\Actions\ShipperCard\Concerns;

use App\Models\ShipperCard;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Chaque action relit la carte sous verrou, dans sa transaction : de deux actions simultanées, une seule passe. */
trait LocksShipperCard
{
    private function lock(ShipperCard $card): ShipperCard
    {
        $fresh = ShipperCard::query()->lockForUpdate()->findOrFail($card->getKey());
        $card->setRawAttributes($fresh->getAttributes(), true);

        return $card->unsetRelations();
    }

    /** Verrouille, puis vérifie le droit avec le compte, le rôle et la structure actuels : ils ont pu changer entre-temps. */
    private function lockAs(User $user, string $ability, ShipperCard $card): ShipperCard
    {
        $this->lock($card);
        Gate::forUser($user->fresh())->authorize($ability, $card);

        return $card;
    }
}
