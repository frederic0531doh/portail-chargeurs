<?php

namespace App\Actions\Observatory;

use App\Actions\Observatory\Concerns\SetsPublication;
use App\Exceptions\ActionRefused;
use App\Models\ObservatoryPublication;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Publie une publication : elle paraît à sa date (`published_at`, aujourd'hui si elle est vide), pour les visiteurs si
 * elle est publique, sinon pour les chargeurs connectés.
 */
class PublishPublication
{
    use SetsPublication;

    /**
     * @return bool faux si la publication était déjà publiée
     *
     * @throws ActionRefused observatory.file_missing
     */
    public function handle(ObservatoryPublication $publication, User $by): bool
    {
        Gate::forUser($by)->authorize('publish', $publication);

        return $this->setPublication($publication, true, $by, function (ObservatoryPublication $publication) {
            if (! $publication->hasFile()) {
                throw ActionRefused::because('observatory.file_missing');
            }
        });
    }
}
