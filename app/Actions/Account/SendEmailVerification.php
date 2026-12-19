<?php

namespace App\Actions\Account;

use App\Enums\CodePurpose;
use App\Exceptions\PortailException;
use App\Models\User;
use App\Notifications\Account\VerifyEmailAddress;
use App\Support\OneTimeCodes;

/** Un seul e-mail pour tous : lien (portail web) et code à 6 chiffres (application mobile). */
class SendEmailVerification
{
    public function __construct(private OneTimeCodes $codes) {}

    /** @param  bool  $codeRequired  l'appelant n'a que le code (application mobile) : refuse s'il n'est plus délivré */
    public function handle(User $user, bool $codeRequired = false): void
    {
        if ($user->hasVerifiedEmail()) {
            return;
        }

        $code = $this->codes->issue($user, CodePurpose::EmailVerification);

        if ($code === null && $codeRequired) {
            throw new PortailException(429, 'auth.too_many_codes', __('domain.too_many_codes'));
        }

        $user->notify(new VerifyEmailAddress($code));
    }
}
