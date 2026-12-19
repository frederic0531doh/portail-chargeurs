<?php

namespace App\Http\Controllers\Portail\Support;

/** Nombres affichés dans la langue courante, sans décimales inutiles. */
final class Figure
{
    /** « 38 400,5 » ou « 38,400.5 ». */
    public static function format(int|float|string $value): string
    {
        return app()->isLocale('fr') ? self::write($value, ',', "\u{00A0}") : self::write($value, '.', ',');
    }

    /** Valeur d'un champ, que BscFields::normalize() sait relire : « 38 400,5 » ou « 38 400.5 ». */
    public static function input(int|float|string|null $value): ?string
    {
        return $value === null ? null : self::write($value, app()->isLocale('fr') ? ',' : '.', ' ');
    }

    private static function write(int|float|string $value, string $decimal, string $thousands): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, $decimal, $thousands), '0'), $decimal);
    }
}
