<?php

use App\Enums\DutStatus;
use App\Models\Convoy;
use App\Models\DutDocument;
use App\Models\Organization;
use App\Models\Vehicle;

/** Fonctions communes aux tests du module Convois (chargées par tests/Pest.php). */

/** Véhicule suivi (boîtier attribué) de la structure. */
function trackedVehicle(Organization $organization, string $plate, ?string $tracker = null): Vehicle
{
    return Vehicle::factory()->for($organization)->tracked($tracker ?? 'TRK-'.str_replace(' ', '', $plate))->create(['plate' => $plate]);
}

/** DUT émis pour le véhicule (même immatriculation de tracteur). */
function dutFor(Vehicle $vehicle, DutStatus $status = DutStatus::Issued): DutDocument
{
    return dutAt($status, $vehicle->organization()->first(), ['tractor_plate' => $vehicle->plate, 'trailer_plate' => null]);
}

/**
 * Convoi créé directement (sans l'action), avec ses véhicules et DUT.
 *
 * @param  array<int, array{0: Vehicle, 1?: ?DutDocument}>  $lines
 */
function convoyWith(Organization $organization, array $lines, array $attributes = []): Convoy
{
    $convoy = Convoy::factory()->for($organization)->create($attributes);

    foreach ($lines as $line) {
        $convoy->vehicles()->attach($line[0], ['dut_document_id' => ($line[1] ?? null)?->id]);
        ($line[1] ?? null)?->forceFill(['convoy_id' => $convoy->id])->save();
    }

    return $convoy->fresh();
}

/** @return array{tracker_id: string, lat: float, lng: float, speed_kmh: ?float, recorded_at: string} */
function gpsPoint(Vehicle $vehicle, float $lat, float $lng, ?float $speed, DateTimeInterface $at): array
{
    return ['tracker_id' => $vehicle->tracker_id, 'lat' => $lat, 'lng' => $lng, 'speed_kmh' => $speed, 'recorded_at' => $at->format(DATE_ATOM)];
}
