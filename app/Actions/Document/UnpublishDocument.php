<?php

namespace App\Actions\Document;

use App\Actions\Document\Concerns\SetsDocumentPublication;
use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Retire un document de la publication : son adresse de téléchargement répond 404. */
class UnpublishDocument
{
    use SetsDocumentPublication;

    /** @return bool faux si le document n'était pas publié */
    public function handle(Document $document, User $by): bool
    {
        Gate::forUser($by)->authorize('publish', $document);

        return $this->setPublication($document, false, $by);
    }
}
