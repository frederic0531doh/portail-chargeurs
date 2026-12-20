<?php

namespace App\Actions\Fortify;

use App\Actions\Account\ChangePassword;
use App\Models\User;
use App\Rules\CurrentPassword;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

class UpdateUserPassword implements UpdatesUserPasswords
{
    public function __construct(private ChangePassword $changePassword) {}

    /** @param  array<string, mixed>  $input */
    public function update(User $user, array $input): void
    {
        $data = Validator::make($input, [
            'current_password' => ['bail', 'required', 'string', new CurrentPassword($user)],
            'password' => ['required', 'string', 'max:255', 'confirmed', Password::default()],
        ])->validateWithBag('updatePassword');

        $this->changePassword->handle($user, $data['password'], keepSessionId: session()->getId());
    }
}
