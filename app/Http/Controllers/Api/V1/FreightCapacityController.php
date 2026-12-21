<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Freight\CloseFreightCapacity;
use App\Actions\Freight\PublishFreightCapacity;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Freight\ListFreightCapacitiesRequest;
use App\Http\Requests\Api\V1\Freight\ListMyFreightCapacitiesRequest;
use App\Http\Requests\Api\V1\Freight\StoreFreightCapacityRequest;
use App\Http\Resources\V1\FreightCapacityResource;
use App\Models\FreightCapacity;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Camions disponibles des transporteurs. `can:view,capacity` (routes/api.php) répond 404 hors de la place de marché. */
class FreightCapacityController extends Controller
{
    /** Place de marché : camions disponibles des structures vérifiées, y compris les siens (`is_mine`). */
    public function index(ListFreightCapacitiesRequest $request): AnonymousResourceCollection
    {
        $query = FreightCapacity::query()->available()->with('organization');
        $request->applyFilters($query);

        return FreightCapacityResource::collection($request->paginate($query));
    }

    /** Camions de la structure active, tous statuts. Filtre `filter[status]`. */
    public function mine(ListMyFreightCapacitiesRequest $request): AnonymousResourceCollection
    {
        $query = $request->user()->currentOrganization()->freightCapacities()->with('organization');

        if ($statuses = $request->statuses()) {
            $query->whereIn('status', $statuses);
        }

        return FreightCapacityResource::collection($request->paginate($query));
    }

    /** Publie des camions disponibles au nom de la structure active (transporteur). */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function store(StoreFreightCapacityRequest $request, PublishFreightCapacity $publish): JsonResponse
    {
        $capacity = $publish->handle($request->user()->currentOrganization(), $request->user(), $request->validated());

        return (new FreightCapacityResource($capacity->load('organization')))->response()->setStatusCode(201);
    }

    public function show(FreightCapacity $capacity): FreightCapacityResource
    {
        return new FreightCapacityResource($capacity->load('organization'));
    }

    /** Les camions ne sont plus disponibles. */
    public function close(Request $request, FreightCapacity $capacity, CloseFreightCapacity $close): FreightCapacityResource
    {
        return new FreightCapacityResource($close->handle($capacity, $request->user())->load('organization'));
    }
}
