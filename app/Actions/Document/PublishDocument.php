<?php

namespace App\Actions\Document;

use App\Actions\Document\Concerns\SetsDocumentPublication;
use App\Exceptions\ActionRefused;
use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Publie un document : il devient téléchargeable par tous (route `documents.download`). */
class PublishDocument
{
    use SetsDocumentPublication;

    /**
     * @return bool faux si le document était déjà publié
     *
     * @throws ActionRefused document.file_missing
     */
    public function handle(Document $document, User $by): bool
    {
        Gate::forUser($by)->authorize('publish', $document);

        return $this->setPublication($document, true, $by, function (Document $document) {
            if (! $document->hasFile()) {
                throw ActionRefused::because('document.file_missing');
            }
        });
    }
}
