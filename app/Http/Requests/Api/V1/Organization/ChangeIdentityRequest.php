<?php

namespace App\Http\Requests\Api\V1\Organization;

use App\Actions\Organization\ChangeOrganizationIdentity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ChangeIdentityRequest extends FormRequest
{
    /** Droit vérifié avant les champs : une saisie ne renseigne pas un membre qui n'a pas ce droit. */
    public function authorize(): bool
    {
        return Gate::authorize('changeIdentity', $this->user()->currentOrganization())->allowed();
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ChangeOrganizationIdentity::rules($this->user()->currentOrganization());
    }
}
