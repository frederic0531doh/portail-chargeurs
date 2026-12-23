<?php

namespace App\Actions\Document;

use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Retire un document (`deleted_at`), publié ou non : il disparaît du portail et son adresse répond 404. Le fichier est
 * conservé sur le disque privé, pour un retrait réversible ; sa purge est à décider avec l'OIC.
 */
class DeleteDocument
{
    public function handle(Document $document, User $by): void
    {
        Gate::forUser($by)->authorize('delete', $document);

        DB::transaction(function () use ($document, $by) {
            $fresh = Document::query()->lockForUpdate()->findOrFail($document->getKey());
            $document->setRawAttributes($fresh->getAttributes(), true);
            $wasPublished = (bool) $document->is_published;
            $document->delete();
            $document->logActivity('document.deleted', ['kind' => $document->kind->value, 'was_published' => $wasPublished], $by);
        });
    }
}
