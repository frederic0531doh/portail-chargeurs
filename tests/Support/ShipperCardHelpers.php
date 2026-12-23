<?php

use App\Enums\ShipperCardStatus;
use App\Models\Organization;
use App\Models\ShipperCard;
use Illuminate\Support\Str;

/** Fonctions communes aux tests de la carte du chargeur (chargées par tests/Pest.php). */

/** Carte au statut voulu ; une carte émise a un numéro, un QR code et une échéance (dans un an par défaut). */
function cardAt(ShipperCardStatus $status, Organization $organization, array $data = []): ShipperCard
{
    $card = ShipperCard::factory()->for($organization)->create();
    $issued = $status !== ShipperCardStatus::Pending;
    $card->forceFill([
        'status' => $status,
        ...($issued
            ? ['number' => 'TEST-'.Str::upper(Str::random(8)), 'issued_at' => now(), 'expires_at' => ShipperCard::endOfDay(now()->toImmutable()->addYear()), 'qr_token' => Str::random(40)]
            : ['requested_at' => now()]),
        ...$data,
    ])->save();

    return $card->fresh();
}
