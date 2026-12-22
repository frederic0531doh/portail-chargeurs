<?php

namespace App\Actions\Service;

use App\Actions\Service\Concerns\SetsPublication;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Retire la fiche du portail et de l'application (accueil, menus, aide, API). Ses pièces restent exigées pour le BSC
 * (App\Support\Bsc\RequiredDocuments). Sans effet si elle est déjà masquée.
 */
class UnpublishService
{
    use SetsPublication;

    /** @return bool faux si la fiche était déjà masquée */
    public function handle(Service $service, User $by): bool
    {
        Gate::forUser($by)->authorize('publish', $service);

        return $this->setPublication($service, false, 'service.unpublished', $by);
    }
}
