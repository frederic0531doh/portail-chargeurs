<?php

namespace App\Support\Dut;

use App\Enums\DutStatus;
use App\Models\DutDocument;

/**
 * Contrôle public d'un DUT par son QR code (page `/verifier/dut/{token}` et API). Seules ces informations sortent :
 * jamais le chauffeur, la marchandise ni la structure. Liste à confirmer par l'OIC.
 */
final class DutVerification
{
    private const PUBLIC = ['reference', 'status', 'issued_at', 'departure_at', 'carrier_name', 'tractor_plate', 'trailer_plate', 'origin', 'destination'];

    /** @return array<string, mixed>|null colonnes de PUBLIC (statut et dates convertis) et `is_valid` ; null : jeton inconnu, répondre 404 */
    public static function find(string $token): ?array
    {
        $dut = DutDocument::query()->whereNotNull('qr_token')->where('qr_token', $token)->first();

        return $dut ? [
            ...$dut->only(self::PUBLIC),
            'is_valid' => in_array($dut->status, [DutStatus::Issued, DutStatus::InTransit], true),
        ] : null;
    }
}
