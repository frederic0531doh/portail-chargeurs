<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Seminar\RegisterSeminarParticipant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Seminar\ListSeminarRequest;
use App\Http\Requests\Api\V1\Seminar\StoreSeminarRegistrationRequest;
use App\Http\Resources\V1\SeminarRegistrationResource;
use App\Http\Resources\V1\SeminarSessionResource;
use App\Models\SeminarSession;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Calendrier des séminaires (sans jeton) et inscription d'un participant (jeton requis). */
class SeminarController extends Controller
{
    /** Sessions publiées qui ne sont pas terminées, annulées comprises. Filtres `filter[kind]` et `filter[city]`. */
    public function index(ListSeminarRequest $request): AnonymousResourceCollection
    {
        $query = SeminarSession::query()->calendar()->withCount('activeRegistrations');

        if ($kind = $request->validated('filter.kind')) {
            $query->where('kind', $kind);
        }

        if ($city = $request->validated('filter.city')) {
            $query->where('city', 'like', '%'.addcslashes($city, '%_\\').'%');
        }

        return SeminarSessionResource::collection($request->paginate($query));
    }

    /** Une session publiée (404 sinon). */
    public function show(Request $request, SeminarSession $session): SeminarSessionResource
    {
        Gate::forUser(SeminarSessionResource::reader($request))->authorize('view', $session);

        return new SeminarSessionResource($session->loadCount('activeRegistrations'));
    }

    /** Inscrit un participant au nom de la structure active (201). Titulaire ou gestionnaire, structure vérifiée. */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function register(StoreSeminarRegistrationRequest $request, SeminarSession $session, RegisterSeminarParticipant $register): JsonResponse
    {
        $registration = $register->handle($session, $request->user()->currentOrganization(), $request->user(), $request->validated());

        return (new SeminarRegistrationResource($registration->load(SeminarRegistrationController::RELATIONS)))->response()->setStatusCode(201);
    }
}
