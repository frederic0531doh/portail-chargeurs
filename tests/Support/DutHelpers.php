<?php

use App\Enums\DutStatus;
use App\Models\DutDocument;
use App\Models\Organization;
use Illuminate\Support\Str;

/** Fonctions communes aux tests du module DUT (chargées par tests/Pest.php). */

/** @return array<string, mixed> saisie complète */
function dutInput(array $data = []): array
{
    return [
        'carrier_name' => 'Transporteur de test', 'tractor_plate' => '1234 AB 01', 'trailer_plate' => '5678 CD 01',
        'driver_name' => 'Chauffeur de test', 'driver_phone' => '+225 07 00 00 00 00', 'driver_license' => 'PERMIS-TEST',
        'origin' => 'Abidjan', 'destination' => 'Bouaké', 'goods_description' => 'Ciment en sacs', 'weight_kg' => 28000,
        'departure_at' => '2026-12-22', ...$data,
    ];
}

/** DUT complet, au statut voulu. */
function dutAt(DutStatus $status, Organization $organization, array $data = []): DutDocument
{
    $dut = DutDocument::factory()->for($organization)->create();
    $issued = ! in_array($status, [DutStatus::Draft, DutStatus::Cancelled], true);
    $dut->forceFill([...dutInput(), 'status' => $status, ...($issued ? ['issued_at' => now(), 'qr_token' => Str::random(40)] : []), ...$data])->save();

    return $dut->fresh();
}
