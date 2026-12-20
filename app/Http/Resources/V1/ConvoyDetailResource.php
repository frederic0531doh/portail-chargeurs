<?php

namespace App\Http\Resources\V1;

use App\Enums\ConvoyEventType;
use App\Models\Convoy;
use App\Models\ConvoyEvent;
use App\Models\ConvoyVehicle;
use App\Models\VehiclePosition;
use App\Support\Convoy\ConvoyPositions;
use Illuminate\Http\Request;

/** @mixin Convoy — attend aussi `convoyVehicles.vehicle`, `convoyVehicles.dutDocument` et `events.checkpoint`. */
class ConvoyDetailResource extends ConvoyResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $latest = ConvoyPositions::latest($this->resource);
        $events = $this->events->sortByDesc(fn (ConvoyEvent $event) => [$event->occurred_at?->getTimestamp(), $event->id]);

        return [
            ...parent::toArray($request),
            'vehicles' => $this->convoyVehicles->map(fn (ConvoyVehicle $line) => [
                'uuid' => $line->vehicle->uuid,
                'plate' => $line->vehicle->plate,
                'type' => $line->vehicle->type?->value,
                'tracked' => $line->vehicle->isTracked(),
                'dut' => $line->dutDocument?->only(['uuid', 'reference']),
                'arrived_at' => $line->arrived_at?->toIso8601String(),
                'last_position' => self::position($latest[$line->vehicle_id] ?? null),
            ])->values(),
            'checkpoints' => $events->where('type', ConvoyEventType::CheckpointPassed)->sortBy(fn (ConvoyEvent $event) => [$event->occurred_at?->getTimestamp(), $event->id])
                ->filter(fn (ConvoyEvent $event) => $event->checkpoint !== null)
                ->map(fn (ConvoyEvent $event) => [
                    'uuid' => $event->checkpoint->uuid,
                    'name' => $event->checkpoint->name,
                    'kind' => $event->checkpoint->kind->value,
                    'passed_at' => $event->occurred_at?->toIso8601String(),
                ])->values(),
            'events' => $events->take((int) config('portail.convoys.events_shown'))->map(fn (ConvoyEvent $event) => [
                'type' => $event->type->value,
                'type_label' => $event->type->label(),
                'checkpoint' => $event->checkpoint?->only(['uuid', 'name']),
                'minutes' => $event->type === ConvoyEventType::LongStop ? ($event->data['minutes'] ?? null) : null,
                'occurred_at' => $event->occurred_at?->toIso8601String(),
            ])->values(),
        ];
    }

    /** @return array{lat: float, lng: float, speed_kmh: ?float, heading: ?int, recorded_at: string}|null */
    public static function position(?VehiclePosition $position): ?array
    {
        return $position === null ? null : [
            'lat' => (float) $position->lat,
            'lng' => (float) $position->lng,
            'speed_kmh' => $position->speed_kmh === null ? null : (float) $position->speed_kmh,
            'heading' => $position->heading,
            'recorded_at' => $position->recorded_at->toIso8601String(),
        ];
    }
}
