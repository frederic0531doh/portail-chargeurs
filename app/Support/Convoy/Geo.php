<?php

namespace App\Support\Convoy;

/** Calculs géographiques simples, sans service externe. */
final class Geo
{
    private const EARTH_RADIUS_M = 6371000;

    /** Distance à vol d'oiseau, en mètres (formule de haversine). */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1, sqrt($a)));
    }
}
