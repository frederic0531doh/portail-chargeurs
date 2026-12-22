<?php

namespace App\Actions\Service;

use App\Models\Document;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Détache un document de la fiche : il reste dans la bibliothèque des documents, sans fiche. */
class UnlinkServiceDocument
{
    /** @return bool faux si le document n'était pas rattaché à cette fiche */
    public function handle(Service $service, Document $document, User $by): bool
    {
        Gate::forUser($by)->authorize('update', $service);

        return DB::transaction(function () use ($service, $document, $by) {
            $current = Document::query()->lockForUpdate()->findOrFail($document->getKey())->service_id;

            if ($current === null || (int) $current !== $service->getKey()) {
                return false;
            }

            $document->forceFill(['service_id' => null])->save();
            $document->setRelation('service', null);
            $service->logActivity('service.document_unlinked', ['document' => $document->uuid], $by);

            return true;
        });
    }
}
