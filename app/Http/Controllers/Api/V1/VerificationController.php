<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Dut\DutVerification;
use App\Support\ShipperCard\CardVerification;
use Illuminate\Http\JsonResponse;

class VerificationController extends Controller
{
    /**
     * Contrôle d'un DUT par le jeton de son QR code : validité, trajet, transporteur et immatriculations seulement.
     *
     * @unauthenticated
     */
    public function dut(string $token): JsonResponse
    {
        $dut = DutVerification::find($token) ?? abort(404);

        return response()->json(['data' => [
            ...$dut,
            'status' => $dut['status']->value,
            'status_label' => $dut['status']->label(),
            'status_color' => $dut['status']->color(),
            'issued_at' => $dut['issued_at']?->toIso8601String(),
            'departure_at' => $dut['departure_at']?->toIso8601String(),
        ]]);
    }

    /**
     * Contrôle d'une carte du chargeur par le jeton de son QR code : numéro, structure, statut et validité seulement.
     *
     * @unauthenticated
     */
    public function card(string $token): JsonResponse
    {
        $card = CardVerification::find($token) ?? abort(404);

        return response()->json(['data' => [
            ...$card,
            'status' => $card['status']->value,
            'status_label' => $card['status']->label(),
            'status_color' => $card['status']->color(),
            'issued_at' => $card['issued_at']?->toIso8601String(),
            'expires_at' => $card['expires_at']?->toIso8601String(),
        ]]);
    }
}
