<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Field\CancelFieldRequest;
use App\Actions\Field\CreateFieldRequest;
use App\Actions\Field\SubmitFieldRequest;
use App\Actions\Field\UpdateFieldRequest;
use App\Enums\FieldRequestType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Field\ListFieldRequestRequest;
use App\Http\Requests\Api\V1\Field\StoreFieldRequestRequest;
use App\Http\Requests\Api\V1\Field\UpdateFieldRequestRequest;
use App\Http\Resources\V1\FieldRequestDetailResource;
use App\Http\Resources\V1\FieldRequestResource;
use App\Http\Resources\V1\StatusHistoryResource;
use App\Models\FieldRequest;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Routes d'une demande : `can:view,fieldRequest` (routes/api.php) répond 404 hors de la structure, avant toute validation. */
class FieldRequestController extends Controller
{
    private const RELATIONS = ['organization', 'bscRequest', 'dutDocument', 'convoy', 'payments'];

    private const DETAIL_RELATIONS = [...self::RELATIONS, 'latestPayment', 'escortMission', 'parkingStays', 'warehouseLots'];

    /** Demandes de la structure active. Filtres `filter[type]`, `filter[status]` (valeurs séparées par des virgules) et `filter[q]`. */
    public function index(ListFieldRequestRequest $request): AnonymousResourceCollection
    {
        $query = $request->user()->currentOrganization()->fieldRequests()->with(self::RELATIONS);

        if ($type = $request->validated('filter.type')) {
            $query->where('type', $type);
        }

        if ($statuses = $request->statuses()) {
            $query->whereIn('status', $statuses);
        }

        if ($term = $request->validated('filter.q')) {
            $query->search($term);
        }

        $page = $request->paginate($query);
        FieldRequest::loadParkings($page->items());

        return FieldRequestResource::collection($page);
    }

    /** Nouveau brouillon (201), ou demande déjà créée avec le même `client_uuid` (200, sans modification). */
    public function store(StoreFieldRequestRequest $request, CreateFieldRequest $create): JsonResponse
    {
        $fieldRequest = $create->handle(
            $request->user()->currentOrganization(),
            $request->user(),
            FieldRequestType::from($request->validated('type')),
            $request->validated(),
        );

        return $this->detail($fieldRequest)->response()->setStatusCode($fieldRequest->wasRecentlyCreated ? 201 : 200);
    }

    /** Demande complète : informations manquantes, paiement, mission, entrées au parc, lots et actions possibles. */
    public function show(FieldRequest $fieldRequest): FieldRequestDetailResource
    {
        return $this->detail($fieldRequest);
    }

    /** Enregistre `requested_for` et quelques champs de `details` d'un brouillon. */
    public function update(UpdateFieldRequestRequest $request, FieldRequest $fieldRequest, UpdateFieldRequest $update): FieldRequestDetailResource
    {
        return $this->detail($update->handle($fieldRequest, $request->user(), $request->validated()));
    }

    /** Envoie la demande à l'OIC, après un contrôle complet. */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function submit(Request $request, FieldRequest $fieldRequest, SubmitFieldRequest $submit): FieldRequestDetailResource
    {
        return $this->detail($submit->handle($fieldRequest, $request->user()));
    }

    /** Annule un brouillon, ou une demande envoyée ou confirmée avant le jour souhaité. */
    public function cancel(Request $request, FieldRequest $fieldRequest, CancelFieldRequest $cancel): FieldRequestDetailResource
    {
        return $this->detail($cancel->handle($fieldRequest, $request->user()));
    }

    /** Changements de statut, du plus récent au plus ancien. */
    public function history(FieldRequest $fieldRequest): AnonymousResourceCollection
    {
        return StatusHistoryResource::collection(
            $fieldRequest->statusHistories()->with('user')->get()->each->setRelation('subject', $fieldRequest),
        );
    }

    private function detail(FieldRequest $fieldRequest): FieldRequestDetailResource
    {
        return new FieldRequestDetailResource($fieldRequest->load(self::DETAIL_RELATIONS));
    }
}
