<?php

namespace App\Actions\Bsc;

use App\Actions\Bsc\Concerns\LocksBsc;
use App\Enums\ReviewStatus;
use App\Exceptions\ActionRefused;
use App\Models\BscDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Retire une pièce d'un dossier modifiable. Suppression logique : le fichier est conservé (domaine.md, règle 9). */
class RemoveBscDocument
{
    use LocksBsc;

    public function handle(BscDocument $document, User $user): void
    {
        $bsc = $document->bscRequest;
        Gate::forUser($user)->authorize('update', $bsc);

        DB::transaction(function () use ($document, $bsc, $user) {
            $this->ensureEditable($this->lock($bsc));
            $document = $bsc->documents()->findOrFail($document->getKey());

            if ($document->status === ReviewStatus::Accepted) {
                throw ActionRefused::because('bsc.document_locked');
            }

            $document->delete();
            $bsc->logActivity('bsc_request.document_removed', ['kind' => $document->kind->value], $user);
        });
    }
}
