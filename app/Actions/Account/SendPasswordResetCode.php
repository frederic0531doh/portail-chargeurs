<?php

namespace App\Actions\Account;

use App\Enums\CodePurpose;
use App\Enums\UserType;
use App\Models\User;
use App\Notifications\Account\PasswordResetCode;
use App\Support\OneTimeCodes;
use Illuminate\Support\Str;

/** Mot de passe oublié dans l'application mobile. Reste silencieux si le compte n'existe pas. */
class SendPasswordResetCode
{
    public function __construct(private OneTimeCodes $codes) {}

    public function handle(string $email): void
    {
        $user = self::account($email);
        $code = $user ? $this->codes->issue($user, CodePurpose::PasswordReset) : null;

        if ($code !== null) {
            $user->notify(new PasswordResetCode($code));
        }
    }

    public static function account(string $email): ?User
    {
        return User::query()->where([
            'email' => Str::lower(trim($email)),
            'type' => UserType::Shipper,
            'is_active' => true,
        ])->first();
    }
}
