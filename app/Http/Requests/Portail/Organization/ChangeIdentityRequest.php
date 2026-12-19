<?php

namespace App\Http\Requests\Portail\Organization;

use App\Actions\Organization\ChangeOrganizationIdentity;
use Illuminate\Foundation\Http\FormRequest;

/** Informations contrôlées d'une structure vérifiée, avec l'accord sur la nouvelle vérification. */
class ChangeIdentityRequest extends FormRequest
{
    public const BAG = 'identity';

    protected $errorBag = self::BAG;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ChangeOrganizationIdentity::rules($this->route('organization'));
    }
}
