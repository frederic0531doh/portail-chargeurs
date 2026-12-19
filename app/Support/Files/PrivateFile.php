<?php

namespace App\Support\Files;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Envoi d'un fichier du disque « private ». L'appelant a déjà vérifié la signature de l'URL et la policy.
 * Toujours en pièce jointe : un fichier reçu d'un chargeur ne s'exécute jamais dans la page.
 */
final class PrivateFile
{
    /** Durée d'une adresse signée (docs/portail/api.md). */
    public const LINK_MINUTES = 15;

    public static function exists(?string $path): bool
    {
        return $path !== null && Storage::disk('private')->exists($path);
    }

    public static function download(?string $path, string $name): StreamedResponse
    {
        abort_unless(self::exists($path), 404);

        return Storage::disk('private')->download($path, $name, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
