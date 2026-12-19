<?php

namespace App\Http\Requests\Portail\Organization;

use App\Actions\Organization\AddOrganizationDocument;
use App\Http\Controllers\Portail\Support\UploadLimit;
use Illuminate\Foundation\Http\FormRequest;

/** Remplacement d'une pièce. Chaque pièce a son formulaire dans la page, donc son sac d'erreurs. */
class ReplaceDocumentRequest extends FormRequest
{
    public static function bag(string $uuid): string
    {
        return 'piece-'.$uuid;
    }

    protected function prepareForValidation(): void
    {
        $this->errorBag = self::bag($this->route('document')->uuid);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return AddOrganizationDocument::replacementRules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return UploadLimit::messages('organization');
    }
}
