<?php

namespace App\Http\Middleware\Api;

use App\Enums\ApiClientKind;
use App\Models\ApiClient;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Jeton `Authorization: Bearer` d'un client `api_clients` de type `telemetry`, actif ; sinon 401. */
class AuthenticateTelemetryClient
{
    public const ATTRIBUTE = 'telemetry_client';

    public function handle(Request $request, Closure $next): Response
    {
        $client = ApiClient::findActive($request->bearerToken(), ApiClientKind::Telemetry) ?? throw new AuthenticationException;
        $request->attributes->set(self::ATTRIBUTE, $client);

        return $next($request);
    }
}
