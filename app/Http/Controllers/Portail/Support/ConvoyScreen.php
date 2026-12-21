<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\ConvoyEventType;
use App\Enums\ConvoyStatus;
use App\Enums\DutStatus;
use App\Enums\VerificationStatus;
use App\Models\Checkpoint;
use App\Models\Convoy;
use App\Models\ConvoyEvent;
use App\Models\ConvoyVehicle;
use App\Models\DutDocument;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePosition;
use App\Support\Convoy\ConvoyPositions;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Textes et données des écrans de la géolocalisation (App-Geolocalisation.dc.html). Lecture seule : droits, statuts et
 * contrôles viennent du domaine (App\Support\Convoy, App\Actions\Convoy).
 */
class ConvoyScreen
{
    /** Convois de la colonne « Mes convois », à côté de la carte : les convois en cours d'abord. */
    public const SHOWN = 10;

    public static function route(Convoy $convoy): string
    {
        return $convoy->origin.' → '.$convoy->destination;
    }

    /** @return array<string, mixed> relations à charger, avec les lignes dans leur ordre de création */
    public static function relations(): array
    {
        return [
            'convoyVehicles' => fn ($query) => $query->orderBy('id'),
            'convoyVehicles.vehicle',
            'convoyVehicles.dutDocument',
            'destinationCheckpoint',
            'events' => fn ($query) => $query->where('type', ConvoyEventType::CheckpointPassed)->with('checkpoint')->orderBy('occurred_at')->orderBy('id'),
        ];
    }

    /**
     * Convoi et dernières positions, pour la carte (JavaScript) et la liste textuelle qui l'accompagne.
     *
     * @return array{uuid: string, reference: string, status: string, moving: bool, vehicles: list<array<string, mixed>>}
     */
    public function mapData(Convoy $convoy): array
    {
        $latest = ConvoyPositions::latest($convoy);

        return [
            'uuid' => $convoy->uuid,
            'reference' => $convoy->reference,
            'status' => $convoy->status->value,
            'moving' => $convoy->isMoving(),
            'vehicles' => $convoy->convoyVehicles->map(fn (ConvoyVehicle $line) => [
                'uuid' => $line->vehicle->uuid,
                'plate' => $line->vehicle->plate,
                'tracked' => $line->vehicle->isTracked(),
                'position' => self::position($latest[$line->vehicle_id] ?? null),
            ])->values()->all(),
        ];
    }

    /**
     * Ligne de la liste qui accompagne la carte : position, heure et vitesse, ou pourquoi il n'y en a pas. Même
     * composition que vehicleText() dans resources/js/portail.js, qui la refait à chaque actualisation.
     *
     * @param  array{tracked: bool, position: ?array<string, mixed>}  $vehicle  élément de mapData()['vehicles']
     */
    public static function vehicleText(array $vehicle): string
    {
        $position = $vehicle['position'];

        return match (true) {
            $position !== null => implode(' · ', array_filter([$position['coords'], $position['time'], $position['speed']])),
            ! $vehicle['tracked'] => __('portail.convoys.no_tracker'),
            default => __('portail.convoys.no_position'),
        };
    }

    /**
     * Point affiché : coordonnées pour la carte, textes pour la liste.
     *
     * @return array{lat: float, lng: float, at: string, time: string, speed: ?string, coords: string}|null
     */
    public static function position(?VehiclePosition $position): ?array
    {
        return $position === null ? null : self::point((float) $position->lat, (float) $position->lng, $position->recorded_at, $position->speed_kmh);
    }

    /** @return array{lat: float, lng: float, at: string, time: string, speed: ?string, coords: string} */
    public static function point(float $lat, float $lng, CarbonInterface $at, int|float|string|null $speed = null): array
    {
        return [
            'lat' => $lat,
            'lng' => $lng,
            'at' => $at->toIso8601String(),
            'time' => BscScreen::moment($at),
            'speed' => self::speed($speed),
            'coords' => __('portail.convoys.coords', ['lat' => self::coordinate($lat), 'lng' => self::coordinate($lng)]),
        ];
    }

    public static function speed(int|float|string|null $speed): ?string
    {
        return $speed === null ? null : __('portail.convoys.speed_value', ['speed' => Figure::format(round((float) $speed))]);
    }

    /**
     * Vitesse du point le plus récent du convoi, ou null.
     *
     * @param  array{vehicles: list<array<string, mixed>>}  $map  résultat de mapData()
     */
    public function lastSpeed(array $map): ?string
    {
        $positions = collect($map['vehicles'])->pluck('position')->filter()->sortByDesc('at');

        return $positions->first()['speed'] ?? null;
    }

    /** « Arrivé le … », « Prévue le … » ou « Non renseignée ». */
    public static function arrival(Convoy $convoy): string
    {
        return match (true) {
            $convoy->arrived_at !== null => __('portail.convoys.eta.arrived', ['date' => BscScreen::moment($convoy->arrived_at)]),
            $convoy->eta !== null => __('portail.convoys.eta.expected', ['date' => BscScreen::moment($convoy->eta)]),
            default => __('portail.convoys.eta.none'),
        };
    }

    /**
     * Points de passage : départ, points franchis (événements du suivi), arrivée. Aucun arrêt prévu n'existe au contrat.
     *
     * @return list<array{name: string, time: string, done: bool}>
     */
    public function points(Convoy $convoy): array
    {
        $passed = $convoy->events->filter(fn (ConvoyEvent $event) => $event->type === ConvoyEventType::CheckpointPassed && $event->checkpoint !== null);

        return [
            [
                'name' => __('portail.convoys.point.departure', ['place' => $convoy->origin]),
                'time' => $convoy->departed_at ? BscScreen::moment($convoy->departed_at) : __('portail.convoys.point.not_departed'),
                'done' => $convoy->departed_at !== null,
            ],
            ...$passed->map(fn (ConvoyEvent $event) => [
                'name' => $event->checkpoint->name,
                'time' => $event->occurred_at ? BscScreen::moment($event->occurred_at) : '',
                'done' => true,
            ])->values()->all(),
            [
                'name' => __('portail.convoys.point.arrival', ['place' => $convoy->destination]),
                'time' => match (true) {
                    $convoy->arrived_at !== null => BscScreen::moment($convoy->arrived_at),
                    $convoy->status === ConvoyStatus::Cancelled => $convoy->status->label(),
                    $convoy->eta !== null => __('portail.convoys.eta.expected', ['date' => BscScreen::moment($convoy->eta)]),
                    default => __('portail.convoys.point.not_arrived'),
                },
                'done' => $convoy->arrived_at !== null,
            ],
        ];
    }

    /** @return Collection<int, DutDocument> DUT des véhicules du convoi */
    public function duts(Convoy $convoy): Collection
    {
        return $convoy->convoyVehicles->pluck('dutDocument')->filter()->unique('id')->values();
    }

    /**
     * Pourquoi cet utilisateur ne peut pas faire avancer ce convoi ; vide s'il le peut, ou s'il n'y a plus rien à faire.
     *
     * @return list<string>
     */
    public function blockers(User $user, Convoy $convoy): array
    {
        if (! $convoy->isActive() || $user->can('track', $convoy)) {
            return [];
        }

        return [__('portail.convoys.blocked.'.($convoy->organization->verification_status === VerificationStatus::Suspended ? 'suspended' : 'role'))];
    }

    /**
     * Arrêts prolongés en cours dans les convois de la structure : nombre de véhicules et le plus ancien.
     *
     * @return array{count: int, note: string}
     */
    public function longStops(Organization $organization): array
    {
        $lines = ConvoyVehicle::query()->whereNotNull('long_stop_at')
            ->whereIn('convoy_id', $organization->convoys()->whereIn('status', Convoy::MOVING)->select('id'))
            ->with('convoy')->orderBy('resting_since')->get();
        $first = $lines->first();

        return [
            'count' => $lines->count(),
            'note' => $first === null ? __('portail.convoys.kpi.no_long_stop') : __('portail.convoys.kpi.long_stop_note', [
                'reference' => $first->convoy->reference,
                'duration' => self::duration($first->resting_since ?? $first->long_stop_at),
            ]),
        ];
    }

    /** « 42 min » ou « 1 h 05 », depuis la date donnée. */
    public static function duration(CarbonInterface $since): string
    {
        $minutes = max(0, (int) $since->diffInMinutes(now()));

        return $minutes < 60
            ? __('portail.convoys.minutes', ['count' => $minutes])
            : __('portail.convoys.hours', ['hours' => intdiv($minutes, 60), 'minutes' => sprintf('%02d', $minutes % 60)]);
    }

    /** @return array<string, string> zones de destination définies par l'OIC */
    public function zoneOptions(): array
    {
        return ['' => __('portail.convoys.form.zone_none')]
            + Checkpoint::query()->orderBy('name')->orderBy('id')->get(['uuid', 'name', 'kind'])
                ->mapWithKeys(fn (Checkpoint $checkpoint) => [$checkpoint->uuid => $checkpoint->name.' · '.$checkpoint->kind->label()])->all();
    }

    /**
     * Véhicules proposés à la création d'un convoi, chacun avec les DUT qu'il peut porter. Simple aide à la saisie :
     * CreateConvoy refait tous les contrôles (convoi en cours, statut et immatriculation du DUT).
     *
     * @return Collection<int, array{vehicle: Vehicle, duts: array<string, string>}>
     */
    public function vehicleChoices(Organization $organization): Collection
    {
        $duts = $organization->dutDocuments()->whereIn('status', [DutStatus::Issued, DutStatus::InTransit])
            ->whereDoesntHave('convoy', fn (Builder $query) => $query->whereIn('status', Convoy::ACTIVE))
            ->latest()->latest('id')->get(['id', 'uuid', 'reference', 'tractor_plate', 'origin', 'destination'])
            ->groupBy(fn (DutDocument $dut) => Vehicle::comparablePlate($dut->tractor_plate));

        return $organization->vehicles()->whereDoesntHave('activeConvoys')->orderBy('plate')->get()
            ->map(fn (Vehicle $vehicle) => [
                'vehicle' => $vehicle,
                'duts' => ['' => __('portail.convoys.form.no_dut')] + ($duts[Vehicle::comparablePlate($vehicle->plate)] ?? collect())
                    ->mapWithKeys(fn (DutDocument $dut) => [$dut->uuid => implode(' · ', array_filter([$dut->reference, DutScreen::route($dut)]))])->all(),
            ]);
    }

    private static function coordinate(float $value): string
    {
        $text = number_format($value, 5, app()->isLocale('fr') ? ',' : '.', '');

        return str_starts_with($text, '-') ? "\u{2212}".substr($text, 1) : $text;
    }
}
