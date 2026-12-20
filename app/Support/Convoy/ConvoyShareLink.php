<?php

namespace App\Support\Convoy;

use App\Enums\ConvoyStatus;
use App\Models\Convoy;
use App\Models\VehiclePosition;
use App\Support\PortailUrl;
use Carbon\CarbonImmutable;

/**
 * Lien de suivi temporaire d'un convoi, montré à un tiers : jeton signé, sans colonne, valable
 * `portail.convoys.share_ttl_hours`. Non révocable avant son échéance. Page `/suivi/{token}` (portail) et
 * `GET /api/v1/track/{token}`. Seules ces informations sortent : jamais les immatriculations, la structure, les DUT ni
 * le chauffeur.
 */
final class ConvoyShareLink
{
    public const PATTERN = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.[0-9]{10}\.[0-9a-f]{40}';

    /** @return array{token: string, url: string, expires_at: CarbonImmutable} */
    public static function create(Convoy $convoy): array
    {
        $expires = CarbonImmutable::now()->addHours((int) config('portail.convoys.share_ttl_hours'))->startOfSecond();
        $token = $convoy->uuid.'.'.$expires->getTimestamp().'.'.self::signature($convoy->uuid, $expires->getTimestamp());

        return ['token' => $token, 'url' => PortailUrl::to('suivi/'.$token, app()->getLocale()), 'expires_at' => $expires];
    }

    /**
     * Informations publiques du convoi, ou null : lien falsifié, expiré, ou convoi annulé ou supprimé (répondre 404).
     *
     * @return array{reference: string, status: ConvoyStatus, origin: string, destination: string, eta: ?CarbonImmutable,
     *     departed_at: ?CarbonImmutable, arrived_at: ?CarbonImmutable, last_position_at: ?CarbonImmutable,
     *     vehicles_count: int, positions: list<array{lat: float, lng: float, recorded_at: CarbonImmutable}>,
     *     expires_at: CarbonImmutable}|null
     */
    public static function find(string $token): ?array
    {
        if (! preg_match('/^'.self::PATTERN.'$/', $token)) {
            return null;
        }

        [$uuid, $expires, $signature] = explode('.', $token);

        if (! hash_equals(self::signature($uuid, (int) $expires), $signature) || (int) $expires < now()->getTimestamp()) {
            return null;
        }

        $convoy = Convoy::query()->where('uuid', $uuid)->withCount('vehicles')->first();

        if ($convoy === null || $convoy->status === ConvoyStatus::Cancelled) {
            return null;
        }

        return [
            ...$convoy->only(['reference', 'status', 'origin', 'destination', 'eta', 'departed_at', 'arrived_at', 'last_position_at', 'vehicles_count']),
            'positions' => $convoy->isMoving() ? self::lastPositions($convoy) : [],
            'expires_at' => CarbonImmutable::createFromTimestamp((int) $expires),
        ];
    }

    /** @return list<array{lat: float, lng: float, recorded_at: CarbonImmutable}> */
    private static function lastPositions(Convoy $convoy): array
    {
        return ConvoyPositions::latest($convoy)->map(fn (VehiclePosition $position) => [
            'lat' => (float) $position->lat,
            'lng' => (float) $position->lng,
            'recorded_at' => $position->recorded_at->toImmutable(),
        ])->values()->all();
    }

    private static function signature(string $uuid, int $expires): string
    {
        return substr(hash_hmac('sha256', "convoy-share|{$uuid}|{$expires}", (string) config('app.key')), 0, 40);
    }
}
