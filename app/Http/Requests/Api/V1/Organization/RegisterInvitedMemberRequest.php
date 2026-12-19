<?php

namespace App\Http\Requests\Api\V1\Organization;

use App\Actions\Account\RegisterShipper;
use App\Actions\Organization\RegisterInvitedMember;

class RegisterInvitedMemberRequest extends InvitationTokenRequest
{
    /** Exécuté avant la validation des champs. */
    public function authorize(): bool
    {
        RegisterShipper::ensureOpen();

        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...RegisterInvitedMember::rules(),
            'device_name' => ['required', 'string', 'max:255'],
        ];
    }
}
