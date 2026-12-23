<?php

namespace App\Actions\Observatory;

use App\Actions\Observatory\Concerns\ValidatesPublication;
use App\Models\ObservatoryPublication;
use App\Models\User;
use App\Rules\PdfDocument;
use App\Support\Files\PrivateUpload;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

/**
 * Dépose une publication de l'Observatoire (PDF), toujours non publiée et, sauf choix contraire, réservée aux chargeurs
 * connectés. Fichier sur le disque privé.
 */
class CreatePublication
{
    use ValidatesPublication;

    /** @param  array<string, mixed>  $data  champs de rules(), dont `file` (UploadedFile) ; les autres sont ignorés */
    public function handle(User $by, array $data): ObservatoryPublication
    {
        Gate::forUser($by)->authorize('create', ObservatoryPublication::class);
        $data = $this->validated($data, partial: false);

        return PrivateUpload::transaction($data['file'], ObservatoryPublication::FOLDER, function (Closure $store) use ($by, $data) {
            $publication = (new ObservatoryPublication)->fill(['is_public' => false, ...Arr::except($data, 'file')])
                ->forceFill([...$store(), 'is_published' => false]);
            $publication->save();
            $publication->logActivity('observatory_publication.created', [
                'kind' => $publication->kind->value,
                'is_public' => $publication->is_public,
                'size' => $publication->size,
            ], $by);

            return $publication->refresh();
        }, PdfDocument::class);
    }
}
