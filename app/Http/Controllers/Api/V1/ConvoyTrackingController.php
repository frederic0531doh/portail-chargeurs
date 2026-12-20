<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Convoy\ConvoyShareLink;
use Illuminate\Http\JsonResponse;

class ConvoyTrackingController extends Controller
{
    /**
     * Suivi partagé d'un convoi : statut, trajet, dates et dernières positions, sans immatriculation ni structure.
     *
     * @unauthenticated
     */
    public function __invoke(string $token): JsonResponse
    {
        $convoy = ConvoyShareLink::find($token) ?? abort(404);

        return response()->json(['data' => [
            'reference' => $convoy['reference'],
            'status' => $convoy['status']->value,
            'status_label' => $convoy['status']->label(),
            'status_color' => $convoy['status']->color(),
            'route' => ['origin' => $convoy['origin'], 'destination' => $convoy['destination']],
            'eta' => $convoy['eta']?->toIso8601String(),
            'departed_at' => $convoy['departed_at']?->toIso8601String(),
            'arrived_at' => $convoy['arrived_at']?->toIso8601String(),
            'last_position_at' => $convoy['last_position_at']?->toIso8601String(),
            'vehicles_count' => $convoy['vehicles_count'],
            'positions' => array_map(fn (array $position) => [...$position, 'recorded_at' => $position['recorded_at']->toIso8601String()], $convoy['positions']),
            'expires_at' => $convoy['expires_at']->toIso8601String(),
        ]]);
    }
}
