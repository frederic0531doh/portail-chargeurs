<?php

namespace App\Actions\Document;

use App\Actions\Document\Concerns\ValidatesDocument;
use App\Models\Document;
use App\Models\User;
use App\Rules\PublicDocumentFile;
use App\Support\Files\PrivateUpload;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Remplace le fichier d'un document. Le document garde son `uuid` (les liens restent valables) et sa publication.
 * L'ancien fichier est supprimé du disque après l'enregistrement, sauf s'il sert encore à un autre document.
 */
class ReplaceDocumentFile
{
    use ValidatesDocument;

    public function handle(Document $document, User $by, UploadedFile $file): Document
    {
        Gate::forUser($by)->authorize('update', $document);
        Validator::make(['file' => $file], self::fileRules())->validate();

        $old = PrivateUpload::transaction($file, Document::FOLDER, function (Closure $store) use ($document, $by) {
            $fresh = Document::query()->lockForUpdate()->findOrFail($document->getKey());
            $document->setRawAttributes($fresh->getAttributes(), true);
            $old = ['disk' => $document->path ? $document->fileDisk() : null, 'path' => $document->path];
            $before = ['mime_type' => $document->mime_type, 'size' => $document->size];

            $document->forceFill([...$store(), 'disk' => Document::DISK])->save();
            $document->logActivity('document.file_replaced', [
                'before' => $before,
                'after' => ['mime_type' => $document->mime_type, 'size' => $document->size],
            ], $by);

            return $old;
        }, PublicDocumentFile::class);

        $this->deleteUnusedFile($old['disk'], $old['path']);

        return $document;
    }

    /** Après l'enregistrement : un échec de suppression laisse un fichier orphelin, jamais un document sans fichier. */
    private function deleteUnusedFile(?string $disk, ?string $path): void
    {
        if ($disk === null || blank($path)) {
            return;
        }

        $stillUsed = Document::withTrashed()->where('path', $path)
            ->where(fn ($query) => $disk === 'public'
                ? $query->where('disk', 'public')->orWhereNull('disk')
                : $query->where('disk', $disk))
            ->exists();

        if (! $stillUsed) {
            rescue(fn () => Storage::disk($disk)->delete($path), report: false);
        }
    }
}
