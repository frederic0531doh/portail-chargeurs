<?php

namespace App\Http\Requests\Auth;

use Laravel\Fortify\Http\Requests\VerifyEmailRequest;

/** Lien de vérification du portail web : identifiant public (`uuid`), jamais l'`id` interne. */
class VerifyEmailLinkRequest extends VerifyEmailRequest
{
    public function authorize(): bool
    {
        return hash_equals($this->user()->uuid, (string) $this->route('id'))
            && hash_equals(sha1($this->user()->getEmailForVerification()), (string) $this->route('hash'));
    }
}
