<?php

namespace App\Http\Requests\Portail\Organization;

use App\Actions\Organization\InviteMember;
use Illuminate\Foundation\Http\FormRequest;

/** Invitation d'un membre. */
class InviteMemberRequest extends FormRequest
{
    public const BAG = 'invitation';

    protected $errorBag = self::BAG;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return InviteMember::rules();
    }
}
