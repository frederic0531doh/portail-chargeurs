<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Organization\AddOrganizationDocument;
use App\Actions\Organization\RemoveOrganizationDocument;
use App\Enums\OrganizationDocumentKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ReplaceDocumentRequest;
use App\Http\Requests\Api\V1\Organization\StoreDocumentRequest;
use App\Http\Resources\V1\OrganizationDocumentResource;
use App\Models\OrganizationDocument;
use App\Support\Files\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pièces de vérification. Une pièce d'une autre structure est introuvable (policy `view`, vérifiée par la route). */
class OrganizationDocumentController extends Controller
{
    /** Pièces de la structure, de la plus ancienne à la plus récente. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $organization = $request->user()->currentOrganization();
        Gate::authorize('viewDocuments', $organization);

        return OrganizationDocumentResource::collection($organization->documents()->get());
    }

    /** Ajoute une pièce : PDF, JPG ou PNG, 10 Mo au plus. */
    public function store(StoreDocumentRequest $request, AddOrganizationDocument $add): JsonResponse
    {
        $document = $add->handle($request->user()->currentOrganization(), $request->user(), $request->enum('kind', OrganizationDocumentKind::class), $request->file('file'));

        return (new OrganizationDocumentResource($document))->response()->setStatusCode(201);
    }

    /** Remplace une pièce qui n'a pas été acceptée ; la nouvelle a son propre identifiant. */
    public function replace(ReplaceDocumentRequest $request, OrganizationDocument $document, AddOrganizationDocument $add): JsonResponse
    {
        return (new OrganizationDocumentResource($add->replace($document, $request->user(), $request->file('file'))))->response()->setStatusCode(201);
    }

    /** Fichier d'une pièce. Adresse fournie par `download_url`, à appeler avec le jeton. */
    public function download(OrganizationDocument $document): StreamedResponse
    {
        return PrivateFile::download($document->path, $document->original_name);
    }

    /** Retire une pièce qui n'a pas été acceptée par l'OIC. */
    public function destroy(Request $request, OrganizationDocument $document, RemoveOrganizationDocument $remove): Response
    {
        $remove->handle($document, $request->user());

        return response()->noContent();
    }
}
