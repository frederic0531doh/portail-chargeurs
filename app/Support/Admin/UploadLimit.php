<?php

namespace App\Support\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Taille des fichiers envoyés depuis l'administration. Deux limites s'ajoutent : celle du module (configuration du
 * portail) et celle de PHP (`upload_max_filesize`, `post_max_size`), réglée sur le serveur et jamais modifiée ici.
 * Au-delà de `post_max_size`, PHP vide l'envoi : la page d'origine est rouverte avec ?envoi=trop-volumineux.
 */
final class UploadLimit
{
    public const QUERY = 'envoi';

    public const TOO_LARGE = 'trop-volumineux';

    /** Octets d'une valeur de php.ini (« 2M », « 512K », « 0 » = sans limite). */
    public static function iniBytes(string $key): int
    {
        $value = trim((string) ini_get($key));

        if ($value === '' || is_numeric($value)) {
            return (int) $value;
        }

        return (int) $value * match (strtoupper(substr($value, -1))) {
            'G' => 1024 ** 3,
            'M' => 1024 ** 2,
            'K' => 1024,
            default => 1,
        };
    }

    /** Limite de PHP pour un fichier envoyé seul, ou null sans limite. */
    public static function serverBytes(): ?int
    {
        $limits = array_filter([self::iniBytes('upload_max_filesize'), self::iniBytes('post_max_size')], fn (int $bytes) => $bytes > 0);

        return $limits === [] ? null : min($limits);
    }

    /** Taille réellement acceptée : la plus petite des deux limites. */
    public static function effectiveBytes(int $moduleKilobytes): int
    {
        return min(array_filter([$moduleKilobytes * 1024, self::serverBytes()]));
    }

    /** Le serveur refuse des fichiers que le module accepterait. */
    public static function serverIsStricter(int $moduleKilobytes): bool
    {
        return self::serverBytes() !== null && self::serverBytes() < $moduleKilobytes * 1024;
    }

    /** « 20 Mo », « 2 Mo », « 512 Ko ». */
    public static function label(int $bytes): string
    {
        foreach (['Go' => 1024 ** 3, 'Mo' => 1024 ** 2, 'Ko' => 1024] as $unit => $factor) {
            if ($bytes >= $factor) {
                return ($bytes % $factor === 0 ? (string) ($bytes / $factor) : number_format($bytes / $factor, 1, ',', "\u{202F}")).' '.$unit;
            }
        }

        return $bytes.' o';
    }

    /** L'envoi dépasse `post_max_size` : PHP n'a transmis ni les champs ni le fichier. */
    public static function exceedsPostLimit(Request $request): bool
    {
        $max = self::iniBytes('post_max_size');

        return $max > 0 && (int) $request->server('CONTENT_LENGTH') > $max;
    }

    /** Page rouverte après un envoi trop gros pour PHP. */
    public static function isTooLargeReturn(Request $request): bool
    {
        return $request->query(self::QUERY) === self::TOO_LARGE;
    }

    public static function tooLargeMessage(): string
    {
        $server = self::serverBytes();

        return 'Envoi refusé par le serveur : le fichier est trop volumineux'
            .($server ? ' (le serveur accepte '.self::label($server).' au plus)' : '')
            .'. Rien n’a été enregistré : choisissez un fichier plus léger et saisissez à nouveau le formulaire.';
    }

    /**
     * Message d'un fichier que PHP a refusé (règle `uploaded` de Laravel), selon la cause.
     */
    public static function uploadFailedMessage(?UploadedFile $file): string
    {
        return match ($file?->getError()) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Le fichier dépasse la taille acceptée par le serveur ('
                .self::label((int) self::serverBytes()).' au plus). Choisissez un fichier plus léger ; l’équipe technique peut relever cette limite.',
            UPLOAD_ERR_PARTIAL => 'Le fichier n’a été reçu qu’en partie : envoyez-le à nouveau.',
            default => 'L’envoi du fichier a échoué : envoyez-le à nouveau.',
        };
    }

    /** Adresse de retour après un envoi trop gros : la page d'administration d'origine, sinon null. */
    public static function returnUrl(Request $request): ?string
    {
        $referer = (string) $request->headers->get('referer');
        $parts = parse_url($referer);

        if (! is_array($parts) || ($parts['host'] ?? null) !== $request->getHost()) {
            return null;
        }

        $path = $parts['path'] ?? '/';

        if ($path !== '/admin' && ! str_starts_with($path, '/admin/')) {
            return null;
        }

        return strtok($referer, '?#').'?'.self::QUERY.'='.self::TOO_LARGE;
    }
}
