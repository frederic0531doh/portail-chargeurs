<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Convoy\CreateVehicle;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Convoy\ListVehicleRequest;
use App\Http\Requests\Api\V1\Convoy\StoreVehicleRequest;
use App\Http\Resources\V1\VehicleResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VehicleController extends Controller
{
    /** Véhicules de la structure active. Filtre `filter[q]` : immatriculation, avec ou sans espaces ni tirets. */
    public function index(ListVehicleRequest $request): AnonymousResourceCollection
    {
        $query = $request->user()->currentOrganization()->vehicles()->with('activeConvoys');

        if ($term = $request->validated('filter.q')) {
            $query->search($term);
        }

        return VehicleResource::collection($request->paginate($query));
    }

    /** Nouveau véhicule (titulaire ou gestionnaire). Le boîtier GPS est attribué par l'OIC. */
    public function store(StoreVehicleRequest $request, CreateVehicle $create): JsonResponse
    {
        $vehicle = $create->handle($request->user()->currentOrganization(), $request->user(), $request->validated());

        return (new VehicleResource($vehicle->load('activeConvoys')))->response()->setStatusCode(201);
    }
}
