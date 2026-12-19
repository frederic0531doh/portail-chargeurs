<?php

namespace App\Http\Requests\Portail\Organization;

use App\Actions\Organization\ChangeMemberRole;
use Illuminate\Foundation\Http\FormRequest;

/** Nouveau rôle d'un membre. */
class ChangeRoleRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ChangeMemberRole::rules();
    }
}
