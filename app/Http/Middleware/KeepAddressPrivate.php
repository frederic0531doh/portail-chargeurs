<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adresse contenant un jeton : jamais transmise à un autre site ni gardée en cache, même sur une page d'erreur (419, 429).
 * L'attribut fait retirer les ressources externes du layout (polices).
 */
class KeepAddressPrivate
{
    public const ATTRIBUTE = 'portail.private_address';

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(self::ATTRIBUTE, true);

        $response = $next($request);
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
