<?php

namespace App\Support\Admin;

use Carbon\CarbonImmutable;

/** Mise en forme française des valeurs d'indicateurs de l'Observatoire (« 1 250,5 »), sans passer par un flottant. */
final class IndicatorSheet
{
    /** `$value` : nombre décimal écrit avec un point (« 1250.5000 »), ou null. */
    public static function value(?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $negative = str_starts_with($value, '-');
        [$integer, $decimals] = array_pad(explode('.', ltrim($value, '+-'), 2), 2, '');
        $integer = ltrim($integer, '0') ?: '0';
        $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', "\u{202F}", $integer);
        $decimals = rtrim($decimals, '0');

        return ($negative ? '-' : '').$grouped.($decimals === '' ? '' : ','.$decimals);
    }

    /** Valeur de saisie (« 1250,5 »), pour le formulaire. */
    public static function input(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return str_replace('.', ',', str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value);
    }

    /** « 2026-03 » → « mars 2026 ». */
    public static function period(string $period): string
    {
        return preg_match('/^\d{4}-\d{2}$/', $period)
            ? CarbonImmutable::createFromFormat('!Y-m', $period)->locale('fr')->isoFormat('MMMM YYYY')
            : $period;
    }
}
