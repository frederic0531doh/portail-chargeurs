<?php

namespace App\Actions\Account;

use App\Enums\CodePurpose;
use App\Models\User;
use App\Support\OneTimeCodes;
use Illuminate\Auth\Events\Verified;
use Illuminate\Validation\ValidationException;

class VerifyEmailWithCode
{
    public function __construct(private OneTimeCodes $codes) {}

    public function handle(User $user, string $code): void
    {
        if ($user->hasVerifiedEmail()) {
            return;
        }

        if (! $this->codes->consume($user, CodePurpose::EmailVerification, $code)) {
            throw ValidationException::withMessages(['code' => __('domain.invalid_code')]);
        }

        $user->markEmailAsVerified();
        $user->logActivity('auth.email_verified', by: $user);
        event(new Verified($user));
    }
}
