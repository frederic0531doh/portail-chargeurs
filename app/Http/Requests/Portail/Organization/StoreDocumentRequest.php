<?php

namespace App\Http\Requests\Portail\Organization;

use App\Actions\Organization\AddOrganizationDocument;
use App\Http\Controllers\Portail\Support\UploadLimit;
use Illuminate\Foundation\Http\FormRequest;

/** Nouvelle pièce de vérification. */
class StoreDocumentRequest extends FormRequest
{
    public const BAG = 'document';

    protected $errorBag = self::BAG;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return AddOrganizationDocument::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return UploadLimit::messages('organization');
    }
}
