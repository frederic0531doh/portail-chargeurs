<?php

namespace App\Actions\Account;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Nouveau mot de passe ; tous les autres accès au compte sont fermés. */
class ChangePassword
{
    public function __construct(private RevokeAccess $revokeAccess) {}

    public function handle(User $user, string $password, ?int $keepTokenId = null, ?string $keepSessionId = null): void
    {
        DB::transaction(function () use ($user, $password, $keepTokenId, $keepSessionId) {
            $user->forceFill(['password' => $password])->save();
            $this->revokeAccess->handle($user, $keepTokenId, $keepSessionId);
            $user->logActivity('auth.password_changed', by: $user);
        });
    }
}
