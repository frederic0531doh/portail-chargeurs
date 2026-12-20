<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Convoy\IngestPositions;
use App\Http\Controllers\Controller;
use App\Http\Middleware\Api\AuthenticateTelemetryClient;
use App\Http\Requests\Api\V1\Convoy\StorePositionsRequest;
use Illuminate\Http\JsonResponse;

class TelemetryController extends Controller
{
    /**
     * Lot de positions GPS d'un client de télématique (jeton `api_clients`). Traitement en file ; un lot rejoué est sans effet.
     *
     * @unauthenticated
     */
    public function positions(StorePositionsRequest $request, IngestPositions $ingest): JsonResponse
    {
        $result = $ingest->handle($request->attributes->get(AuthenticateTelemetryClient::ATTRIBUTE), $request->validated());

        return response()->json(['data' => $result], 202);
    }
}
