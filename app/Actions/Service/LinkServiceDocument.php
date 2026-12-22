<?php

namespace App\Actions\Service;

use App\Exceptions\ActionRefused;
use App\Models\Document;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Rattache à la fiche un document existant sans fiche. Ni le fichier ni la publication du document ne changent ; un
 * document d'une autre fiche est d'abord à détacher.
 */
class LinkServiceDocument
{
    /**
     * @return bool faux si le document était déjà rattaché à cette fiche
     *
     * @throws ActionRefused service.document_elsewhere
     */
    public function handle(Service $service, Document $document, User $by): bool
    {
        Gate::forUser($by)->authorize('update', $service);

        return DB::transaction(function () use ($service, $document, $by) {
            $current = Document::query()->lockForUpdate()->findOrFail($document->getKey())->service_id;

            if ($current !== null && (int) $current === $service->getKey()) {
                return false;
            }

            if ($current !== null) {
                throw ActionRefused::because('service.document_elsewhere');
            }

            $document->forceFill(['service_id' => $service->getKey()])->save();
            $document->setRelation('service', $service);
            $service->logActivity('service.document_linked', ['document' => $document->uuid], $by);

            return true;
        });
    }
}
