<?php

namespace App\Http\Middleware;

use App\Support\Organization\ActiveOrganization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Création depuis l'espace chargeur : refuse l'envoi si la structure active n'est plus celle que le formulaire affichait
 * (autre onglet, autre appareil). À poser sur toute route de création, avec <x-portail.creation-fields /> dans le
 * formulaire. Passe avant le FormRequest : une erreur de saisie ne rouvre jamais la page sur une autre structure sans le dire.
 */
class CheckShownOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        $shown = $request->validate(
            ['organization' => ['required', 'uuid']],
            ['organization.*' => __('portail.organization.shown_missing')],
        )['organization'];

        ActiveOrganization::expect($request->user(), $shown);

        return $next($request);
    }
}
