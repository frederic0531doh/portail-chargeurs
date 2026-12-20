<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Convoy\ArriveConvoy;
use App\Actions\Convoy\CancelConvoy;
use App\Actions\Convoy\CreateConvoy;
use App\Actions\Convoy\DepartConvoy;
use App\Actions\Convoy\ShareConvoy;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Convoy\ConvoyPositionsRequest;
use App\Http\Requests\Api\V1\Convoy\ListConvoyRequest;
use App\Http\Requests\Api\V1\Convoy\StoreConvoyRequest;
use App\Http\Resources\V1\ConvoyDetailResource;
use App\Http\Resources\V1\ConvoyResource;
use App\Models\Convoy;
use App\Models\VehiclePosition;
use App\Support\Convoy\ConvoyPositions;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Routes d'un convoi : `can:view,convoy` (routes/api.php) répond 404 hors de la structure, avant toute validation. */
class ConvoyController extends Controller
{
    private const RELATIONS = ['organization', 'destinationCheckpoint'];

    /** Convois de la structure active, par curseur. Filtres `filter[status]` (valeurs séparées par des virgules) et `filter[q]`. */
    public function index(ListConvoyRequest $request): AnonymousResourceCollection
    {
        $query = $request->user()->currentOrganization()->convoys()->with(self::RELATIONS)->withCount('vehicles');

        if ($statuses = $request->statuses()) {
            $query->whereIn('status', $statuses);
        }

        if ($term = $request->validated('filter.q')) {
            $term = str_replace(['\\', '%', '_'], '', trim($term));
            $query->where(fn ($query) => $query->whereLike('reference', "%{$term}%")->orWhereLike('origin', "%{$term}%")->orWhereLike('destination', "%{$term}%"));
        }

        return ConvoyResource::collection($request->cursorPaginate($query));
    }

    /** Nouveau convoi `planned`, avec ses véhicules et leurs DUT. */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function store(StoreConvoyRequest $request, CreateConvoy $create): JsonResponse
    {
        $convoy = $create->handle($request->user()->currentOrganization(), $request->user(), $request->validated());

        return $this->detail($convoy)->response()->setStatusCode(201);
    }

    /** Convoi complet : véhicules et dernière position, points de passage franchis, derniers événements, actions. */
    public function show(Convoy $convoy): ConvoyDetailResource
    {
        return $this->detail($convoy);
    }

    /** Enregistre le départ (le suivi GPS peut l'avoir déjà fait : 409). */
    public function depart(Request $request, Convoy $convoy, DepartConvoy $depart): ConvoyDetailResource
    {
        return $this->detail($depart->handle($convoy, $request->user()));
    }

    /** Enregistre l'arrivée, faute de zone de destination ou de boîtier (le suivi peut l'avoir déjà fait : 409). */
    public function arrive(Request $request, Convoy $convoy, ArriveConvoy $arrive): ConvoyDetailResource
    {
        return $this->detail($arrive->handle($convoy, $request->user()));
    }

    /** Annule un convoi qui n'est pas parti. */
    public function cancel(Request $request, Convoy $convoy, CancelConvoy $cancel): ConvoyDetailResource
    {
        return $this->detail($cancel->handle($convoy, $request->user()));
    }

    /** Points postérieurs à `since`, par véhicule. Rappeler avec `since = meta.until`. */
    public function positions(ConvoyPositionsRequest $request, Convoy $convoy): JsonResponse
    {
        $page = ConvoyPositions::since($convoy, $request->since(), (int) config('portail.convoys.positions_per_page'));
        $lines = $convoy->convoyVehicles()->with('vehicle')->get()->keyBy('vehicle_id');

        $data = $page['positions']->groupBy('vehicle_id')->map(fn ($positions, $vehicleId) => [
            'vehicle' => $lines[$vehicleId]->vehicle->only(['uuid', 'plate']),
            'positions' => $positions->map(fn (VehiclePosition $position) => ConvoyDetailResource::position($position))->values(),
        ])->sortBy(fn (array $group, $vehicleId) => $lines[$vehicleId]->id)->values();

        return response()->json(['data' => $data, 'meta' => [
            'until' => $page['until']?->toIso8601String(),
            'has_more' => $page['has_more'],
        ]]);
    }

    /** Lien de suivi temporaire, à transmettre à un tiers. */
    public function share(Request $request, Convoy $convoy, ShareConvoy $share): JsonResponse
    {
        $link = $share->handle($convoy, $request->user());

        return response()->json(['data' => [...$link, 'expires_at' => $link['expires_at']->toIso8601String()]]);
    }

    private function detail(Convoy $convoy): ConvoyDetailResource
    {
        return new ConvoyDetailResource($convoy->load([
            ...self::RELATIONS, 'convoyVehicles' => fn ($query) => $query->orderBy('id'), 'convoyVehicles.vehicle', 'convoyVehicles.dutDocument', 'events.checkpoint',
        ])->loadCount('vehicles'));
    }
}
