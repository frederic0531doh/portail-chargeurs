<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;

/**
 * Liens pour choisir un mot de passe, ouverts sur la même page : activation d'un agent (24 heures) et nouveau mot de
 * passe (60 minutes). Chaque sorte a son courtier, donc sa table, sa durée et les comptes qu'elle accepte.
 */
class PasswordLinks
{
    public const ACTIVATION = 'staff_activation';

    /**
     * Courtier qui reconnaît ce lien, ou null s'il n'est pas valable, quelle qu'en soit la raison. Durée minimale fixe :
     * le temps de réponse ne doit pas trahir un compte en attente d'activation.
     */
    public static function broker(mixed $email, mixed $token): ?PasswordBroker
    {
        if (! is_string($email) || ! is_string($token)) {
            return null;
        }

        return (new Timebox)->call(function (Timebox $timebox) use ($email, $token) {
            foreach (self::brokers() as $broker) {
                $user = $broker->getUser(['email' => Str::lower($email)]);

                if ($user !== null && $broker->tokenExists($user, $token)) {
                    $timebox->returnEarly();

                    return $broker;
                }
            }

            return null;
        }, config('auth.timebox_duration', 200000));
    }

    /** Annule tous les liens en attente d'un compte. */
    public static function cancel(User $user): void
    {
        foreach (self::brokers() as $broker) {
            $broker->deleteToken($user);
        }
    }

    /** @return list<PasswordBroker> */
    private static function brokers(): array
    {
        return [Password::broker(self::ACTIVATION), Password::broker(config('fortify.passwords'))];
    }
}
