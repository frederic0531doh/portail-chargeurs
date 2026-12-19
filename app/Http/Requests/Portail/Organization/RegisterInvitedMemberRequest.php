<?php

namespace App\Http\Requests\Portail\Organization;

use App\Actions\Organization\RegisterInvitedMember;
use Illuminate\Foundation\Http\FormRequest;

/** Création du compte d'une personne invitée. L'adresse vient de l'invitation, jamais du formulaire. */
class RegisterInvitedMemberRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return RegisterInvitedMember::rules();
    }
}
