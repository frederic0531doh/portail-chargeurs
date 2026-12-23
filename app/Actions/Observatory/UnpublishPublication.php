<?php

namespace App\Actions\Observatory;

use App\Actions\Observatory\Concerns\SetsPublication;
use App\Models\ObservatoryPublication;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Retire une publication de la publication : elle n'est plus lue ni téléchargée hors de l'administration. */
class UnpublishPublication
{
    use SetsPublication;

    /** @return bool faux si la publication n'était pas publiée */
    public function handle(ObservatoryPublication $publication, User $by): bool
    {
        Gate::forUser($by)->authorize('publish', $publication);

        return $this->setPublication($publication, false, $by);
    }
}
