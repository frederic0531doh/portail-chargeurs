<?php

namespace App\Actions\Observatory;

use App\Actions\Observatory\Concerns\LocksPublication;
use App\Actions\Observatory\Concerns\ValidatesPublication;
use App\Models\ObservatoryPublication;
use App\Models\User;
use App\Rules\PdfDocument;
use App\Support\Files\PrivateUpload;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Remplace le PDF d'une publication : elle garde son `uuid` et sa publication. L'ancien fichier est supprimé du disque
 * après l'enregistrement (un échec laisse un fichier orphelin, jamais une publication sans fichier).
 */
class ReplacePublicationFile
{
    use LocksPublication, ValidatesPublication;

    public function handle(ObservatoryPublication $publication, User $by, UploadedFile $file): ObservatoryPublication
    {
        Gate::forUser($by)->authorize('update', $publication);
        Validator::make(['file' => $file], self::fileRules())->validate();

        $old = PrivateUpload::transaction($file, ObservatoryPublication::FOLDER, function (Closure $store) use ($publication, $by) {
            $this->lock($publication);
            $old = $publication->path;
            $before = ['size' => $publication->size];

            $publication->forceFill($store())->save();
            $publication->logActivity('observatory_publication.file_replaced', ['before' => $before, 'after' => ['size' => $publication->size]], $by);

            return $old;
        }, PdfDocument::class);

        if (filled($old) && ! ObservatoryPublication::withTrashed()->where('path', $old)->exists()) {
            rescue(fn () => Storage::disk(ObservatoryPublication::DISK)->delete($old), report: false);
        }

        return $publication;
    }
}
