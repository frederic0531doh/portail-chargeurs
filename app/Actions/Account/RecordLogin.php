<?php

namespace App\Actions\Account;

use App\Models\User;

class RecordLogin
{
    public function handle(User $user): void
    {
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        $user->logActivity('auth.login', by: $user);
    }
}
