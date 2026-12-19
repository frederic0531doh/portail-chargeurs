<?php

namespace App\Http\Responses;

use App\Enums\UserType;
use App\Models\User;
use App\Support\PortailUrl;
use Laravel\Fortify\Http\Responses\PasswordResetResponse as FortifyPasswordResetResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Après le choix d'un nouveau mot de passe : connexion du portail, ou de l'administration pour un agent OIC.
 * Personne n'est connecté d'office : la double authentification reste demandée. Message flash : `success`.
 */
class PasswordResetResponse extends FortifyPasswordResetResponse
{
    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return parent::toResponse($request);
        }

        $staff = User::query()->where(['email' => $request->input('email'), 'type' => UserType::Staff])->exists();
        $response = $staff ? redirect(PortailUrl::admin($request, 'connexion')) : parent::toResponse($request);

        return $response->with('success', trans($this->status));
    }
}
