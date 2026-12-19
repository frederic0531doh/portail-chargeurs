<?php

namespace App\Listeners;

use Laravel\Sanctum\Events\TokenAuthenticated;

/** Expiration glissante : le jeton utilisé est prolongé, au plus une fois par jour. */
class ExtendAccessToken
{
    public function handle(TokenAuthenticated $event): void
    {
        $days = config('portail.auth.token_ttl_days');

        if ($event->token->expires_at?->lt(now()->addDays($days - 1))) {
            $event->token->forceFill(['expires_at' => now()->addDays($days)])->save();
        }
    }
}
