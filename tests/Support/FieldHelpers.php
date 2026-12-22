<?php

use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Models\FieldRequest;
use App\Models\Organization;
use App\Models\Parking;

/** Fonctions communes aux tests des services de terrain (chargées par tests/Pest.php). */

/** @return array<string, mixed> saisie complète d'un type, `requested_for` dans trois jours */
function fieldInput(FieldRequestType $type, array $details = []): array
{
    $complete = match ($type) {
        FieldRequestType::Parking => ['parking_uuid' => (Parking::query()->where('is_active', true)->first() ?? Parking::factory()->create(['capacity' => 2]))->uuid, 'trucks_count' => 2, 'plates' => ['1234 AB 01']],
        FieldRequestType::BondedWarehouse => ['goods' => 'Pièces détachées', 'weight_t' => 12.5, 'volume_m3' => 40, 'duration' => 'three_months'],
        FieldRequestType::Transit => ['declaration_number' => 'IM7-TEST-001', 'from_location' => 'Terminal à conteneurs', 'to_warehouse' => 'Entrepôt de test', 'containers_count' => 2],
        FieldRequestType::Escort => ['from' => 'Abidjan', 'to' => 'Bouaké', 'vehicles_count' => 3, 'goods' => 'Ciment'],
    };

    return ['requested_for' => now()->addDays(3)->format('Y-m-d').'T08:00', 'details' => [...$complete, ...$details]];
}

/** Demande complète, au statut voulu (enregistrée sans passer par les actions). */
function fieldRequestAt(FieldRequestStatus $status, Organization $organization, FieldRequestType $type = FieldRequestType::Parking, array $data = []): FieldRequest
{
    $input = fieldInput($type);
    $details = $input['details'];

    if (isset($details['parking_uuid'])) {
        $details['parking_id'] = Parking::query()->where('uuid', $details['parking_uuid'])->value('id');
        unset($details['parking_uuid']);
    }

    $request = FieldRequest::factory()->for($organization)->create(['type' => $type]);
    $request->forceFill([
        'status' => $status,
        'requested_for' => now()->addDays(3)->setTime(8, 0),
        'details' => $details,
        ...($status === FieldRequestStatus::Draft ? [] : ['submitted_at' => now()]),
        ...$data,
    ])->save();

    return $request->fresh();
}
