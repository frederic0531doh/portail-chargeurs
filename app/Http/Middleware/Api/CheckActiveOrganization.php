<?php

namespace App\Http\Middleware\Api;

use App\Support\Organization\ActiveOrganization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** En-tête facultatif `X-Organization` : structure affichée par l'application. Après `shipper`. */
class CheckActiveOrganization
{
    public const HEADER = 'X-Organization';

    public function handle(Request $request, Closure $next): Response
    {
        ActiveOrganization::expect($request->user(), $request->header(self::HEADER));

        return $next($request);
    }
}
