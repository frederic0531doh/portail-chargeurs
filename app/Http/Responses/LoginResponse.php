<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Symfony\Component\HttpFoundation\Response;

/** Après connexion : l'espace chargeur, ou l'administration pour un agent OIC. */
class LoginResponse implements LoginResponseContract, TwoFactorLoginResponse
{
    public function toResponse($request): Response
    {
        return $request->wantsJson()
            ? new JsonResponse(['two_factor' => false])
            : redirect()->intended($request->user()->isStaff() ? '/admin' : route('app.dashboard'));
    }
}
