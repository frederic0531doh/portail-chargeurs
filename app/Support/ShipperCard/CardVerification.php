<?php

namespace App\Support\ShipperCard;

use App\Enums\ShipperCardStatus;
use App\Models\ShipperCard;
use Carbon\CarbonInterface;

/**
 * Contrôle public d'une carte du chargeur par son QR code (page `/verifier/carte/{token}` et API). Seules ces
 * informations sortent : numéro, raison sociale, statut, validité, dates d'émission et d'échéance. Jamais de personne,
 * de coordonnées, de NCC, de montant ni de motif de suspension. Liste à confirmer par l'OIC.
 */
final class CardVerification
{
    /**
     * Statut (enum) et dates (Carbon) à convertir par l'appelant.
     *
     * @return array{number: ?string, organization_name: ?string, status: ShipperCardStatus, is_valid: bool, issued_at: ?CarbonInterface, expires_at: ?CarbonInterface}|null null : jeton inconnu, répondre 404
     */
    public static function find(string $token): ?array
    {
        $card = ShipperCard::query()->whereNotNull('qr_token')->where('qr_token', $token)->with('organization:id,legal_name')->first();

        return $card ? [
            'number' => $card->number,
            'organization_name' => $card->organization?->legal_name,
            'status' => $card->status,
            'is_valid' => $card->isValid(),
            'issued_at' => $card->issued_at,
            'expires_at' => $card->expires_at,
        ] : null;
    }
}
