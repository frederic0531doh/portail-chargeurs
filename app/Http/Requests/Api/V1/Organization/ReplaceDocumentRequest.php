<?php

namespace App\Http\Requests\Api\V1\Organization;

use App\Actions\Organization\AddOrganizationDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ReplaceDocumentRequest extends FormRequest
{
    /** Droit vérifié avant les champs : une saisie ne renseigne pas un membre qui n'a pas ce droit. */
    public function authorize(): bool
    {
        return Gate::authorize('manageDocuments', $this->route('document')->organization)->allowed();
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return AddOrganizationDocument::replacementRules();
    }
}
