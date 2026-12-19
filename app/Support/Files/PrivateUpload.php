<?php

namespace App\Support\Files;

use App\Rules\RealDocument;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Réception d'une pièce de chargeur : type lu dans le contenu, disque privé, chemin aléatoire, nom d'origine assaini. */
final class PrivateUpload
{
    /** @return list<mixed> */
    public static function rules(int $maxKilobytes): array
    {
        return ['bail', 'required', 'file', 'max:'.$maxKilobytes, new RealDocument];
    }

    /**
     * Exécute `$save` dans une transaction. Le fichier n'est écrit qu'à l'appel de `$store`, après les contrôles faits
     * sous verrou, et disparaît si la transaction échoue.
     *
     * @template T
     *
     * @param  Closure(Closure(): array{path: string, original_name: string, mime_type: string, size: int}): T  $save
     * @return T
     */
    public static function transaction(UploadedFile $file, string $folder, Closure $save): mixed
    {
        $path = null;

        $store = function () use ($file, $folder, &$path): array {
            $type = RealDocument::typeOf($file);
            $extension = RealDocument::TYPES[$type][0];
            $path = Storage::disk('private')->putFileAs($folder, $file, Str::uuid().'.'.$extension);

            return [
                'path' => $path,
                'original_name' => FileName::clean($file->getClientOriginalName(), $extension),
                'mime_type' => $type,
                'size' => $file->getSize(),
            ];
        };

        try {
            return DB::transaction(fn () => $save($store));
        } catch (Throwable $e) {
            // Rien en base : ne pas laisser de fichier orphelin.
            if ($path) {
                rescue(fn () => Storage::disk('private')->delete($path));
            }

            throw $e;
        }
    }
}
