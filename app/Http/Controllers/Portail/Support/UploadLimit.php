<?php

namespace App\Http\Controllers\Portail\Support;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/** Taille maximale d'un fichier : la plus petite limite entre le domaine et la configuration de PHP. */
final class UploadLimit
{
    private const MB = 1024 * 1024;

    /** Paramètre ajouté par PortailServiceProvider quand PHP a vidé un envoi trop lourd. */
    public const REFUSED = 'fichier=trop-lourd';

    /** @param  'bsc'|'organization'  $module */
    public static function bytes(string $module = 'bsc'): int
    {
        return (int) min(config("portail.{$module}.max_document_kb") * 1024, UploadedFile::getMaxFilesize());
    }

    /** @param  'bsc'|'organization'  $module */
    public static function label(string $module = 'bsc'): string
    {
        return self::format(self::bytes($module));
    }

    /**
     * Messages d'un champ `file`. `uploaded` : fichier refusé par PHP avant d'arriver à l'application.
     *
     * @param  'bsc'|'organization'  $module
     * @return array<string, string>
     */
    public static function messages(string $module = 'bsc'): array
    {
        $tooLarge = __('portail.bsc.errors.file_too_large', ['limit' => self::label($module)]);

        return ['file.required' => __('portail.bsc.errors.file_required'), 'file.max' => $tooLarge, 'file.uploaded' => $tooLarge];
    }

    /**
     * Envoi trop lourd pour PHP, refusé avant l'ouverture de la session : l'erreur est affichée sous le champ `file`.
     *
     * @param  'bsc'|'organization'  $module
     */
    public static function shareRefusal(Request $request, string $bag = 'default', string $module = 'bsc'): void
    {
        [$key, $value] = explode('=', self::REFUSED);

        if ($request->query($key) === $value && ! $request->session()->hasAny(['errors', 'error'])) {
            View::share('errors', (new ViewErrorBag)->put($bag, new MessageBag(['file' => self::messages($module)['file.max']])));
        }
    }

    /** « 245 Ko », « 1,2 Mo » ou « 1.2 MB ». */
    public static function format(int $bytes): string
    {
        [$value, $unit] = $bytes < self::MB ? [max(1, ceil($bytes / 1024)), 'kb'] : [floor($bytes / self::MB * 10) / 10, 'mb'];

        return Figure::format($value)."\u{00A0}".__('portail.bsc.units.'.$unit);
    }
}
