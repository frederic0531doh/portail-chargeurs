<?php

namespace App\Http\Controllers\Portail\Support;

use Illuminate\Http\UploadedFile;

/** Taille maximale d'un fichier : la plus petite limite entre le domaine et la configuration de PHP. */
final class UploadLimit
{
    private const MB = 1024 * 1024;

    public static function bytes(): int
    {
        return (int) min(config('portail.bsc.max_document_kb') * 1024, UploadedFile::getMaxFilesize());
    }

    public static function label(): string
    {
        return self::format(self::bytes());
    }

    /** « 245 Ko », « 1,2 Mo » ou « 1.2 MB ». */
    public static function format(int $bytes): string
    {
        [$value, $unit] = $bytes < self::MB ? [max(1, ceil($bytes / 1024)), 'kb'] : [floor($bytes / self::MB * 10) / 10, 'mb'];

        return Figure::format($value)."\u{00A0}".__('portail.bsc.units.'.$unit);
    }
}
