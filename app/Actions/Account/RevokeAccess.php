<?php

namespace App\Actions\Account;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Ferme les autres accès d'un compte : jetons de l'application mobile et sessions web. */
class RevokeAccess
{
    public function handle(User $user, ?int $exceptTokenId = null, ?string $exceptSessionId = null): void
    {
        $user->tokens()->when($exceptTokenId, fn ($query) => $query->whereKeyNot($exceptTokenId))->delete();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $user->getKey())
                ->when($exceptSessionId, fn ($query) => $query->where('id', '!=', $exceptSessionId))
                ->delete();
        }

        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }
}
