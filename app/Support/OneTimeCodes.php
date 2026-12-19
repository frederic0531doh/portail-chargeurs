<?php

namespace App\Support;

use App\Enums\CodePurpose;
use App\Models\OneTimeCode;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/** Codes à 6 chiffres envoyés par e-mail : durée limitée, usage unique, nombre d'essais limité. */
final class OneTimeCodes
{
    private const ISSUED_PER_HOUR = 5;

    /** Remplace le code précédent. Null si trop de codes ont été demandés depuis une heure. */
    public function issue(User $user, CodePurpose $purpose): ?string
    {
        if (! RateLimiter::attempt("code:{$purpose->value}:{$user->getKey()}", self::ISSUED_PER_HOUR, fn () => true, 3600)) {
            return null;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        OneTimeCode::query()->updateOrCreate(
            ['user_id' => $user->getKey(), 'purpose' => $purpose],
            [
                'code_hash' => $this->hash($user, $purpose, $code),
                'attempts' => 0,
                'expires_at' => now()->addMinutes(config('portail.auth.code_ttl_minutes')),
            ],
        );

        return $code;
    }

    /** Vérifie et consomme le code. Chaque appel compte pour un essai, même en parallèle. */
    public function consume(User $user, CodePurpose $purpose, string $code): bool
    {
        $query = fn () => OneTimeCode::query()->where(['user_id' => $user->getKey(), 'purpose' => $purpose]);

        $counted = $query()->where('expires_at', '>', now())
            ->where('attempts', '<', config('portail.auth.code_max_attempts'))
            ->increment('attempts');

        $hash = $this->hash($user, $purpose, $code);

        return $counted === 1
            && hash_equals((string) $query()->value('code_hash'), $hash)
            && $query()->where('code_hash', $hash)->delete() === 1;
    }

    /** Annule tous les codes en cours d'un compte, quel que soit leur usage. */
    public function revoke(User $user): void
    {
        OneTimeCode::query()->where('user_id', $user->getKey())->delete();
    }

    private function hash(User $user, CodePurpose $purpose, string $code): string
    {
        // L'adresse fait partie de l'empreinte : un code ne vaut que pour l'e-mail qui l'a reçu.
        return hash_hmac('sha256', implode('|', [$user->getKey(), $user->email, $purpose->value, $code]), config('app.key'));
    }
}
