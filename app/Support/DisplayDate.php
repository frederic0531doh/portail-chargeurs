<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Dates affichées dans le fuseau de l'OIC et la langue courante. La base reste en UTC. */
final class DisplayDate
{
    /** `DisplayDate::format($bsc->created_at)` → « 16 déc. 2026 ». `$format` : formats ISO de Carbon. */
    public static function format(?CarbonInterface $date, string $format = 'll'): ?string
    {
        return $date?->copy()->setTimezone(config('portail.timezone'))->locale(app()->getLocale())->isoFormat($format);
    }
}
