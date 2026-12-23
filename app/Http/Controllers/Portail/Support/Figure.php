<?php

namespace App\Http\Controllers\Portail\Support;

/** Nombres affichés dans la langue courante, sans décimales inutiles. */
final class Figure
{
    /** « 38 400,5 » ou « 38,400.5 ». `$decimals` : décimales gardées au plus. */
    public static function format(int|float|string $value, int $decimals = 2): string
    {
        return app()->isLocale('fr') ? self::write($value, ',', "\u{00A0}", $decimals) : self::write($value, '.', ',', $decimals);
    }

    /** Taille d'un fichier : « 850 o », « 12,4 Ko », « 1,2 Mo » ou « 1.2 MB ». */
    public static function size(int $bytes): string
    {
        $units = app()->isLocale('fr') ? ['Go', 'Mo', 'Ko', 'o'] : ['GB', 'MB', 'KB', 'B'];

        foreach ([1024 ** 3, 1024 ** 2, 1024] as $index => $factor) {
            if ($bytes >= $factor) {
                return self::format($bytes / $factor, 1)."\u{00A0}".$units[$index];
            }
        }

        return $bytes."\u{00A0}".$units[3];
    }

    /** Valeur d'un champ, que BscFields::normalize() sait relire : « 38 400,5 » ou « 38 400.5 ». */
    public static function input(int|float|string|null $value): ?string
    {
        return $value === null ? null : self::write($value, app()->isLocale('fr') ? ',' : '.', ' ');
    }

    private static function write(int|float|string $value, string $decimal, string $thousands, int $decimals = 2): string
    {
        $text = number_format((float) $value, $decimals, $decimal, $thousands);

        return $decimals === 0 ? $text : rtrim(rtrim($text, '0'), $decimal);
    }
}
