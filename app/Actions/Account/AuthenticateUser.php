<?php

namespace App\Actions\Account;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Contrôle des identifiants, commun au web et à l'API. Ne dit jamais pourquoi l'accès est refusé.
 * Connexion par e-mail seulement : le « numéro de compte chargeur » est à définir par l'OIC.
 */
class AuthenticateUser
{
    private static ?string $decoy = null;

    public function handle(string $email, string $password, UserType $type): ?User
    {
        $user = User::query()->where('email', Str::lower(trim($email)))->first();

        if (! $user) {
            Hash::check($password, self::$decoy ??= Hash::make(Str::random())); // durée comparable à celle d'un compte existant

            return null;
        }

        if (! Hash::check($password, $user->password) || ! $user->is_active || $user->type !== $type) {
            return null;
        }

        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $password])->save();
        }

        return $user;
    }
}
