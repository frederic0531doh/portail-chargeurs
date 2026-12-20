<?php

namespace App\Support\Convoy;

use App\Models\Convoy;
use App\Models\VehiclePosition;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Positions d'un convoi : points de ses véhicules pendant sa vie (de sa création à son arrivée), jamais avant ni après,
 * quand le véhicule roule pour un autre convoi.
 */
final class ConvoyPositions
{
    /** @return Builder<VehiclePosition> */
    public static function query(Convoy $convoy): Builder
    {
        return VehiclePosition::query()
            ->whereIn('vehicle_positions.vehicle_id', $convoy->convoyVehicles()->select('vehicle_id'))
            ->where('vehicle_positions.recorded_at', '>=', $convoy->created_at->copy()->startOfSecond())
            ->when($convoy->arrived_at, fn (Builder $query, CarbonInterface $end) => $query->where('vehicle_positions.recorded_at', '<=', $end));
    }

    /** @return Collection<int, VehiclePosition> dernier point de chaque véhicule, par identifiant interne du véhicule */
    public static function latest(Convoy $convoy): Collection
    {
        $last = self::query($convoy)->toBase()->selectRaw('vehicle_id, max(recorded_at) as last_recorded_at')->groupBy('vehicle_id');

        return self::query($convoy)
            ->joinSub($last, 'latest', fn ($join) => $join->on('vehicle_positions.vehicle_id', '=', 'latest.vehicle_id')
                ->on('vehicle_positions.recorded_at', '=', 'latest.last_recorded_at'))
            ->select('vehicle_positions.*')->orderBy('vehicle_positions.id')->get()
            ->keyBy('vehicle_id');
    }

    /**
     * Points postérieurs à `$since`, du plus ancien au plus récent. Un lot tronqué s'arrête avant la dernière date, pour
     * qu'un nouvel appel à partir de `until` n'en perde aucun.
     *
     * @return array{positions: Collection<int, VehiclePosition>, until: ?CarbonInterface, has_more: bool}
     */
    public static function since(Convoy $convoy, ?CarbonInterface $since, int $limit): array
    {
        $positions = self::query($convoy)->when($since, fn (Builder $query) => $query->where('recorded_at', '>', $since))
            ->orderBy('recorded_at')->orderBy('id')->limit($limit + 1)->get();
        $hasMore = $positions->count() > $limit;

        if ($hasMore) {
            $next = $positions->pop();
            $last = $positions->last()->recorded_at;

            // Le point suivant a la même date que le dernier : on s'arrête avant cette date, sauf si tout le lot la porte.
            if ($next->recorded_at->equalTo($last)) {
                $complete = $positions->reject(fn (VehiclePosition $position) => $position->recorded_at->equalTo($last))->values();
                $positions = $complete->isEmpty() ? $positions : $complete;
            }
        }

        return ['positions' => $positions, 'until' => $positions->last()?->recorded_at ?? $since, 'has_more' => $hasMore];
    }
}
