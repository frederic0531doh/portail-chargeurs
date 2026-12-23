<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Générateur unique des références métier : `BSC-2026-04812`, `CV-0412`… */
final class Reference
{
    private const YEARLY = ['BSC', 'DUT', 'FRET', 'PARC', 'ERD', 'TRS', 'ESC', 'TCK', 'FORM'];

    private const CONTINUOUS = ['CV'];

    public static function next(string $prefix): string
    {
        $year = self::year($prefix);

        $number = DB::transaction(function () use ($prefix, $year) {
            $sequence = self::sequence($prefix, $year);

            // L'incrément verrouille la ligne jusqu'à la fin de la transaction : pas de doublon possible.
            $sequence->increment('last_number');

            return (int) $sequence->value('last_number');
        });

        return $year === 0
            ? sprintf('%s-%04d', $prefix, $number)
            : sprintf('%s-%d-%05d', $prefix, $year, $number);
    }

    /** Avance la séquence après l'import d'une référence déjà attribuée. */
    public static function reserve(string $reference): void
    {
        if (! preg_match('/^([A-Z]+)-(?:(\d{4})-)?(\d+)$/', $reference, $m)) {
            throw new InvalidArgumentException("Référence non reconnue : {$reference}");
        }

        self::year($m[1]);
        $sequence = self::sequence($m[1], (int) $m[2]);
        $sequence->where('last_number', '<', (int) $m[3])->update(['last_number' => (int) $m[3]]);
    }

    private static function year(string $prefix): int
    {
        return match (true) {
            in_array($prefix, self::YEARLY, true) => now(config('portail.timezone'))->year,
            in_array($prefix, self::CONTINUOUS, true) => 0,
            default => throw new InvalidArgumentException("Préfixe de référence inconnu : {$prefix}"),
        };
    }

    private static function sequence(string $prefix, int $year)
    {
        DB::table('reference_sequences')->insertOrIgnore(['prefix' => $prefix, 'year' => $year, 'last_number' => 0]);

        return DB::table('reference_sequences')->where(['prefix' => $prefix, 'year' => $year]);
    }
}
