<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\TransportMode;
use App\Models\ObservatoryPublication;
use App\Models\User;
use App\Support\DisplayDate;
use App\Support\Observatory\IndicatorSeries;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Observatoire des Transports et de la Logistique de /espace/carte#observatoire : publications lisibles par le chargeur
 * (ObservatoryPublication::visibleTo) et dernières valeurs des indicateurs (IndicatorSeries). Lecture seule, aucune
 * valeur calculée ni inventée.
 */
class ObservatoryScreen
{
    /** Publications affichées dans l'espace. */
    public const PUBLICATIONS = 6;

    /** @return Collection<int, ObservatoryPublication> */
    public function publications(?User $user): Collection
    {
        return ObservatoryPublication::query()->visibleTo($user)
            ->latest('published_at')->latest('id')->limit(self::PUBLICATIONS)->get();
    }

    /**
     * Dernière valeur de chaque série, rangée par mode (maritime, portuaire, routier), modes sans valeur retirés.
     *
     * @return list<array{mode: TransportMode, series: list<array{label: string, value: string, unit: ?string, period: string, source: ?string}>}>
     */
    public function indicators(): array
    {
        $series = IndicatorSeries::get()->groupBy(fn (array $row) => $row['mode']->value);

        return collect(TransportMode::cases())
            ->filter(fn (TransportMode $mode) => $series->has($mode->value))
            ->map(fn (TransportMode $mode) => [
                'mode' => $mode,
                'series' => $series[$mode->value]->map(function (array $row) {
                    $last = end($row['points']);

                    return [
                        'label' => $row['label'],
                        'value' => Figure::format($last['value'], 4),
                        'unit' => $row['unit'],
                        'period' => self::period($last['period']),
                        'source' => $row['source'],
                    ];
                })->values()->all(),
            ])->values()->all();
    }

    /** « 2026-11 » → « novembre 2026 » ; une période illisible est rendue telle quelle. */
    public static function period(string $period): string
    {
        $date = CarbonImmutable::createFromFormat('!Y-m', $period, config('portail.timezone'));

        return $date ? DisplayDate::format($date, 'MMMM YYYY') : $period;
    }

    /** « PDF · 1,2 Mo » ; « PDF » si la taille est inconnue. */
    public static function file(ObservatoryPublication $publication): string
    {
        return $publication->size ? 'PDF · '.Figure::size($publication->size) : 'PDF';
    }
}
