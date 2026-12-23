<?php

namespace App\Support\Observatory;

use App\Enums\TransportMode;
use App\Models\Indicator;
use Illuminate\Support\Collection;

/**
 * Lecture publique des indicateurs : une série par `mode` et `key`, points triés par période. Libellé, unité et source
 * viennent de la période la plus récente. Pour l'API (`GET /observatory/indicators`) et l'écran du portail.
 */
final class IndicatorSeries
{
    /**
     * @param  string|null  $from  AAAA-MM, inclus
     * @param  string|null  $to  AAAA-MM, inclus
     * @return Collection<int, array{mode: TransportMode, key: string, label: string, unit: ?string, source: ?string, points: list<array{period: string, value: float}>}>
     */
    public static function get(?TransportMode $mode = null, ?string $key = null, ?string $from = null, ?string $to = null): Collection
    {
        return Indicator::query()
            ->when($mode, fn ($query) => $query->where('mode', $mode))
            ->when($key, fn ($query) => $query->where('key', $key))
            ->when($from, fn ($query) => $query->where('period', '>=', $from))
            ->when($to, fn ($query) => $query->where('period', '<=', $to))
            ->orderBy('mode')->orderBy('key')->orderBy('period')
            ->get()
            ->groupBy(fn (Indicator $indicator) => $indicator->mode->value.'|'.$indicator->key)
            ->map(function (Collection $points) {
                $latest = $points->last();

                return [
                    'mode' => $latest->mode,
                    'key' => $latest->key,
                    'label' => (string) $latest->t('label'),
                    'unit' => $latest->unit,
                    'source' => $latest->source,
                    'points' => $points->map(fn (Indicator $indicator) => [
                        'period' => $indicator->period,
                        'value' => (float) $indicator->getRawOriginal('value'),
                    ])->values()->all(),
                ];
            })
            ->values();
    }
}
