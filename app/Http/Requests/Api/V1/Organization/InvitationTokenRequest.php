<?php

namespace App\Http\Requests\Api\V1\Organization;

use Illuminate\Foundation\Http\FormRequest;

/** Le jeton du lien d'invitation voyage dans le corps de la requête, jamais dans l'adresse. */
class InvitationTokenRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['token' => ['required', 'string', 'max:255']];
    }
}
