<?php

namespace App\Actions\Convoy;

use App\Actions\Convoy\Concerns\LocksConvoy;
use App\Enums\ConvoyEventType;
use App\Enums\ConvoyStatus;
use App\Models\Checkpoint;
use App\Models\Convoy;
use App\Models\ConvoyVehicle;
use App\Models\Setting;
use App\Models\VehiclePosition;
use App\Support\Convoy\Geo;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Nouveaux points d'un convoi (système), traités dans l'ordre de leur date, véhicule par véhicule : départ au premier
 * point, points de passage, arrêts prolongés, entrée dans la zone de destination, puis statut du convoi. Règles et
 * seuils : docs/portail/domaine.md, « Règles des convois ». Aucune sortie de corridor n'est détectée : aucun corridor
 * n'est défini.
 */
class ProcessConvoyPositions
{
    use LocksConvoy;

    /** @var Collection<int, Checkpoint> */
    private Collection $checkpoints;

    /** @var array<int, true> points de passage déjà franchis par le convoi */
    private array $passed = [];

    public function __construct(
        private DepartConvoy $depart,
        private ArriveConvoy $arrive,
        private StopConvoy $stop,
        private ResumeConvoy $resume,
        private RecordConvoyEvent $record,
    ) {}

    public function handle(Convoy $convoy): void
    {
        DB::transaction(function () use ($convoy) {
            $this->lock($convoy);

            if (! $convoy->isActive()) {
                return;
            }

            $lines = $convoy->convoyVehicles()->with('vehicle')->orderBy('id')->get();
            $points = $lines->mapWithKeys(fn (ConvoyVehicle $line) => [$line->id => $this->newPoints($convoy, $line)]);
            $first = $points->flatten(1)->min('recorded_at');

            if ($first === null) {
                return;
            }

            if ($convoy->status === ConvoyStatus::Planned) {
                $this->depart->handle($convoy, null, $first);
            }

            $destination = $convoy->destinationCheckpoint()->first();
            $this->checkpoints = Checkpoint::query()->when($destination, fn ($query) => $query->whereKeyNot($destination->getKey()))->get();
            $this->passed = array_fill_keys($convoy->events()->where('type', ConvoyEventType::CheckpointPassed)->pluck('checkpoint_id')->filter()->all(), true);

            foreach ($lines as $line) {
                $this->follow($convoy, $line, $points[$line->id], $destination);
            }

            $convoy->forceFill(['last_position_at' => $lines->max('last_position_at')])->save();
            $this->updateStatus($convoy, $lines, $destination);
        });
    }

    /** @return Collection<int, VehiclePosition> points non encore traités du véhicule, pendant la vie du convoi */
    private function newPoints(Convoy $convoy, ConvoyVehicle $line): Collection
    {
        return VehiclePosition::query()->where('vehicle_id', $line->vehicle_id)
            ->when($line->last_position_at,
                fn ($query, CarbonInterface $last) => $query->where('recorded_at', '>', $last),
                fn ($query) => $query->where('recorded_at', '>=', $convoy->created_at->copy()->startOfSecond()))
            ->orderBy('recorded_at')->orderBy('id')->get();
    }

    /** @param  Collection<int, VehiclePosition>  $points */
    private function follow(Convoy $convoy, ConvoyVehicle $line, Collection $points, ?Checkpoint $destination): void
    {
        if ($points->isEmpty()) {
            return;
        }

        $previous = $line->last_position_at === null ? null : VehiclePosition::query()->where('vehicle_id', $line->vehicle_id)
            ->where('recorded_at', '<=', $line->last_position_at)->orderByDesc('recorded_at')->orderByDesc('id')->first();

        foreach ($points as $point) {
            if ($line->arrived_at === null) {
                $this->passCheckpoints($convoy, $line, $point);

                if ($destination?->contains((float) $point->lat, (float) $point->lng)) {
                    $line->forceFill(['arrived_at' => $point->recorded_at, 'resting_since' => null, 'long_stop_at' => null]);
                } else {
                    $this->watchRest($convoy, $line, $point, $previous);
                }
            }

            $previous = $point;
        }

        $line->forceFill(['last_position_at' => $points->last()->recorded_at])->save();
    }

    private function passCheckpoints(Convoy $convoy, ConvoyVehicle $line, VehiclePosition $point): void
    {
        foreach ($this->checkpoints as $checkpoint) {
            if (! isset($this->passed[$checkpoint->id]) && $checkpoint->contains((float) $point->lat, (float) $point->lng)) {
                $this->passed[$checkpoint->id] = true;
                $this->record->handle($convoy, ConvoyEventType::CheckpointPassed, $point->recorded_at, $checkpoint, ['vehicle' => $line->vehicle?->uuid]);
            }
        }
    }

    /** Arrêt en cours : une alerte par arrêt, au-delà de `settings.long_stop_minutes`. Sans vitesse ni point précédent : état inchangé. */
    private function watchRest(Convoy $convoy, ConvoyVehicle $line, VehiclePosition $point, ?VehiclePosition $previous): void
    {
        $atRest = match (true) {
            $point->speed_kmh !== null => (float) $point->speed_kmh < (float) config('portail.convoys.rest_speed_kmh'),
            $previous !== null => Geo::distance((float) $previous->lat, (float) $previous->lng, (float) $point->lat, (float) $point->lng)
                < (float) config('portail.convoys.rest_radius_m'),
            default => null,
        };

        if ($atRest === false) {
            $line->forceFill(['resting_since' => null, 'long_stop_at' => null]);

            return;
        }

        if ($atRest === null) {
            return;
        }

        $line->resting_since ??= $point->recorded_at;
        $minutes = (int) $line->resting_since->diffInMinutes($point->recorded_at);

        if ($line->long_stop_at === null && $minutes >= (int) (Setting::get('long_stop_minutes') ?? 30)) {
            $line->long_stop_at = $point->recorded_at;
            $here = $this->checkpoints->first(fn (Checkpoint $checkpoint) => $checkpoint->contains((float) $point->lat, (float) $point->lng));

            $this->record->handle($convoy, ConvoyEventType::LongStop, $point->recorded_at, $here, [
                'vehicle' => $line->vehicle?->uuid,
                'since' => $line->resting_since->toIso8601String(),
                'minutes' => $minutes,
                'lat' => (float) $point->lat,
                'lng' => (float) $point->lng,
            ]);
        }
    }

    /**
     * Arrivée quand tous les véhicules suivis sont dans la zone de destination ; sinon `stopped` tant qu'un véhicule
     * est en arrêt prolongé, `en_route` ensuite.
     *
     * @param  Collection<int, ConvoyVehicle>  $lines
     */
    private function updateStatus(Convoy $convoy, Collection $lines, ?Checkpoint $destination): void
    {
        $tracked = $lines->filter(fn (ConvoyVehicle $line) => $line->vehicle?->isTracked());

        if ($destination && $tracked->isNotEmpty() && $tracked->every(fn (ConvoyVehicle $line) => $line->arrived_at !== null)) {
            $this->arrive->handle($convoy, null, $tracked->max('arrived_at'));

            return;
        }

        $longStop = $lines->contains(fn (ConvoyVehicle $line) => $line->arrived_at === null && $line->long_stop_at !== null);

        match (true) {
            $longStop && $convoy->status === ConvoyStatus::EnRoute => $this->stop->handle($convoy),
            ! $longStop && $convoy->status === ConvoyStatus::Stopped => $this->resume->handle($convoy),
            default => null,
        };
    }
}
