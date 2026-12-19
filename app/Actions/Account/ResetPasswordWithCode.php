<?php

namespace App\Actions\Account;

use App\Enums\CodePurpose;
use App\Support\OneTimeCodes;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Validation\ValidationException;

class ResetPasswordWithCode
{
    public function __construct(private OneTimeCodes $codes, private ChangePassword $changePassword) {}

    public function handle(string $email, string $code, string $password): void
    {
        $user = SendPasswordResetCode::account($email);

        // Même réponse pour un compte inconnu et pour un code faux.
        if (! $user || ! $this->codes->consume($user, CodePurpose::PasswordReset, $code)) {
            throw ValidationException::withMessages(['code' => __('domain.invalid_code')]);
        }

        $this->changePassword->handle($user, $password);
        event(new PasswordReset($user));
    }
}
