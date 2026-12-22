<?php

namespace App\Actions\Service;

use App\Actions\Service\Concerns\SetsPublication;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Montre la fiche sur le portail et dans l'application. Sans effet si elle est déjà publiée. */
class PublishService
{
    use SetsPublication;

    /** @return bool faux si la fiche était déjà publiée */
    public function handle(Service $service, User $by): bool
    {
        Gate::forUser($by)->authorize('publish', $service);

        return $this->setPublication($service, true, 'service.published', $by);
    }
}
