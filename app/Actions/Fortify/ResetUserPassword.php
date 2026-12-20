<?php

namespace App\Actions\Fortify;

use App\Actions\Account\ChangePassword;
use App\Models\User;
use App\Support\PasswordLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    public function __construct(private ChangePassword $changePassword) {}

    /** @param  array<string, mixed>  $input */
    public function reset(User $user, array $input): void
    {
        $data = Validator::make($input, ['password' => ['required', 'string', 'max:255', 'confirmed', Password::default()]])->validate();

        DB::transaction(function () use ($user, $data) {
            if ($user->isAwaitingActivation()) {
                $user->markEmailAsVerified(); // le lien a été reçu à cette adresse
                PasswordLinks::cancel($user);
            }

            $this->changePassword->handle($user, $data['password']);
        });
    }
}
