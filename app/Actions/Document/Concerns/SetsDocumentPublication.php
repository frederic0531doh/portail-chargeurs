<?php

namespace App\Actions\Document\Concerns;

use App\Models\Document;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/** Publication d'un document, relue sous verrou : sans effet s'il est déjà dans cet état. */
trait SetsDocumentPublication
{
    /**
     * @param  Closure(Document): void|null  $check  contrôle sur la ligne verrouillée, avant le changement
     * @return bool faux si rien n'a changé
     */
    private function setPublication(Document $document, bool $published, User $by, ?Closure $check = null): bool
    {
        return DB::transaction(function () use ($document, $published, $by, $check) {
            $fresh = Document::query()->lockForUpdate()->findOrFail($document->getKey());
            $document->setRawAttributes($fresh->getAttributes(), true);

            if ($document->is_published === $published) {
                return false;
            }

            if ($check) {
                $check($document);
            }

            $document->forceFill(['is_published' => $published])->save();
            $document->logActivity($published ? 'document.published' : 'document.unpublished', [
                'from' => $published ? 'unpublished' : 'published',
                'to' => $published ? 'published' : 'unpublished',
            ], $by);

            return true;
        });
    }
}
