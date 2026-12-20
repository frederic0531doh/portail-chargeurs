<?php

namespace App\Http\Controllers\Portail;

use App\Support\PasswordLinks;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Laravel\Fortify\Http\Controllers\NewPasswordController;

/** Envoi du nouveau mot de passe : Fortify, avec le courtier du lien reçu (FortifyServiceProvider). */
class ResetPasswordController extends NewPasswordController
{
    public function store(Request $request): Responsable
    {
        $request->validate(['token' => ['required', 'string']]);

        return parent::store($request);
    }

    protected function broker(): PasswordBroker
    {
        return PasswordLinks::broker(request()->input('email'), request()->input('token')) ?? parent::broker();
    }
}
