<?php

namespace App\Actions\Fortify;

use App\Actions\Account\RegisterShipper;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    public function __construct(private RegisterShipper $register) {}

    /** @param  array<string, mixed>  $input */
    public function create(array $input): User
    {
        RegisterShipper::ensureOpen();

        return $this->register->handle(Validator::make($input, RegisterShipper::rules())->validate(), app()->getLocale());
    }
}
