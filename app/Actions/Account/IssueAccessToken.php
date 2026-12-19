<?php

namespace App\Actions\Account;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;

/** Jeton de l'application mobile : un seul par appareil, 90 jours glissants. */
class IssueAccessToken
{
    public const ABILITY = 'shipper';

    public function handle(User $user, string $deviceName): NewAccessToken
    {
        return DB::transaction(function () use ($user, $deviceName) {
            $user->tokens()->where('name', $deviceName)->delete();

            return $user->createToken($deviceName, [self::ABILITY], now()->addDays(config('portail.auth.token_ttl_days')));
        });
    }
}
