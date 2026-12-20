<?php

namespace App\Actions\Convoy;

use App\Jobs\Convoy\ProcessConvoyPositionsJob;
use App\Models\ApiClient;
use App\Models\Convoy;
use App\Models\Vehicle;
use App\Models\VehiclePosition;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Lot de positions d'un client de télématique. Seuls sont stockés les points d'un véhicule d'un convoi non terminé,
 * datés après la création du convoi et pas trop loin dans le futur ; un doublon (véhicule, date) est ignoré. Le
 * traitement (départ, points de passage, arrêts, arrivée) suit en file, convoi par convoi.
 */
class IngestPositions
{
    private const RECORDED_AT = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/';

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'positions' => ['required', 'array', 'list', 'min:1', 'max:'.config('portail.convoys.telemetry_batch_size')],
            'positions.*' => ['array'],
            'positions.*.tracker_id' => ['required', 'string', 'max:100'],
            'positions.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'positions.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'positions.*.speed_kmh' => ['sometimes', 'nullable', 'numeric', 'between:0,300'],
            'positions.*.heading' => ['sometimes', 'nullable', 'integer', 'between:0,359'],
            'positions.*.recorded_at' => ['required', 'string', 'regex:'.self::RECORDED_AT, 'date'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data  `positions`
     * @return array{accepted: int, ignored: int}
     */
    public function handle(ApiClient $client, array $data): array
    {
        $points = collect(Validator::make($data, self::rules())->validate()['positions']);
        $vehicles = Vehicle::query()->whereIn('tracker_id', $points->pluck('tracker_id')->unique())
            ->with(['activeConvoys' => fn ($query) => $query->select('convoys.id', 'convoys.created_at')])->get()->keyBy('tracker_id');
        $latest = now()->addMinutes((int) config('portail.convoys.future_tolerance_minutes'));

        $rows = $points->map(function (array $point) use ($vehicles, $latest) {
            $vehicle = $vehicles[$point['tracker_id']] ?? null;
            $convoy = $vehicle?->activeConvoys->first();
            $recordedAt = CarbonImmutable::parse($point['recorded_at'])->utc()->startOfSecond();

            if ($convoy === null || $recordedAt->lt($convoy->created_at->copy()->startOfSecond()) || $recordedAt->gt($latest)) {
                return null;
            }

            return [
                'vehicle_id' => $vehicle->id,
                'lat' => round((float) $point['lat'], 7),
                'lng' => round((float) $point['lng'], 7),
                'speed_kmh' => isset($point['speed_kmh']) ? round((float) $point['speed_kmh'], 1) : null,
                'heading' => $point['heading'] ?? null,
                'recorded_at' => $recordedAt->format('Y-m-d H:i:s'),
                'convoy_id' => $convoy->id,
            ];
        })->filter();

        $rows = $this->withoutDuplicates($rows);

        DB::transaction(function () use ($rows) {
            foreach ($rows->chunk(500) as $chunk) {
                VehiclePosition::query()->insert($chunk->map(fn (array $row) => collect($row)->except('convoy_id')->all())->values()->all());
            }

            Convoy::query()->whereKey($rows->pluck('convoy_id')->unique()->all())->get()
                ->each(fn (Convoy $convoy) => ProcessConvoyPositionsJob::start($convoy));
        });

        return ['accepted' => $rows->count(), 'ignored' => $points->count() - $rows->count()];
    }

    /**
     * Retire les points déjà reçus et les doublons du lot : un lot rejoué n'a aucun effet.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function withoutDuplicates(Collection $rows): Collection
    {
        if ($rows->isEmpty()) {
            return $rows;
        }

        $key = fn (int|string $vehicleId, string $recordedAt) => $vehicleId.'|'.$recordedAt;
        $known = VehiclePosition::query()->toBase()
            ->whereIn('vehicle_id', $rows->pluck('vehicle_id')->unique())
            ->whereBetween('recorded_at', [$rows->min('recorded_at'), $rows->max('recorded_at')])
            ->get(['vehicle_id', 'recorded_at'])
            ->mapWithKeys(fn (object $row) => [$key($row->vehicle_id, CarbonImmutable::parse($row->recorded_at)->format('Y-m-d H:i:s')) => true]);

        return $rows->unique(fn (array $row) => $key($row['vehicle_id'], $row['recorded_at']))
            ->reject(fn (array $row) => isset($known[$key($row['vehicle_id'], $row['recorded_at'])]))
            ->values();
    }
}
