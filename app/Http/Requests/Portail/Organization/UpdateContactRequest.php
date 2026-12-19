<?php

namespace App\Http\Requests\Portail\Organization;

use App\Actions\Organization\UpdateOrganizationContact;
use Illuminate\Foundation\Http\FormRequest;

/** Coordonnées de la structure. Le droit est vérifié par la route, avant les champs : idem pour les requêtes voisines. */
class UpdateContactRequest extends FormRequest
{
    public const BAG = 'contact';

    protected $errorBag = self::BAG;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return UpdateOrganizationContact::rules();
    }
}
