<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** Usage d’un code à 6 chiffres envoyé par e-mail. */
enum CodePurpose: string
{
    use HasLabel;

    case EmailVerification = 'email_verification';
    case PasswordReset = 'password_reset';
}
