<?php

namespace App\Http\Requests\Portail\Organization;

use App\Actions\Organization\ResubmitOrganization;
use Illuminate\Foundation\Http\FormRequest;

/** Correction et renvoi d'une structure refusée : même formulaire, donc même sac d'erreurs, que ChangeIdentityRequest. */
class ResubmitRequest extends FormRequest
{
    public const BAG = 'identity';

    protected $errorBag = self::BAG;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ResubmitOrganization::rules($this->route('organization'));
    }
}
