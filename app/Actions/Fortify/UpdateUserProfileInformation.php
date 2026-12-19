<?php

namespace App\Actions\Fortify;

use App\Actions\Account\UpdateProfile;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    public function __construct(private UpdateProfile $updateProfile) {}

    /** @param  array<string, mixed>  $input */
    public function update(User $user, array $input): void
    {
        $this->updateProfile->handle($user, Validator::make($input, UpdateProfile::rules())->validateWithBag('updateProfileInformation'));
    }
}
