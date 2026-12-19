<?php

namespace App\Http\Requests\Api\V1\Organization;

use App\Actions\Organization\ChangeMemberRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ChangeRoleRequest extends FormRequest
{
    /** Droit vérifié avant les champs : une saisie ne renseigne pas un membre qui n'a pas ce droit. */
    public function authorize(): bool
    {
        return Gate::authorize('manageMembers', $this->user()->currentOrganization())->allowed();
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ChangeMemberRole::rules();
    }
}
