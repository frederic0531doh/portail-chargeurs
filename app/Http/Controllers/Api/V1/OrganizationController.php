<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Organization\ChangeOrganizationIdentity;
use App\Actions\Organization\LeaveOrganization;
use App\Actions\Organization\ResubmitOrganization;
use App\Actions\Organization\UpdateOrganizationContact;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ChangeIdentityRequest;
use App\Http\Requests\Api\V1\Organization\ResubmitRequest;
use App\Http\Requests\Api\V1\Organization\UpdateOrganizationRequest;
use App\Http\Resources\V1\OrganizationDetailResource;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Structure active de l'utilisateur. */
class OrganizationController extends Controller
{
    /** Informations de la structure, rôle et boutons. */
    public function show(Request $request): OrganizationDetailResource
    {
        return new OrganizationDetailResource($request->user()->currentOrganization());
    }

    /** Coordonnées : adresse, ville, téléphone, e-mail. Sans nouvelle vérification. */
    public function update(UpdateOrganizationRequest $request, UpdateOrganizationContact $update): OrganizationDetailResource
    {
        return new OrganizationDetailResource($update->handle($request->user()->currentOrganization(), $request->user(), $request->validated()));
    }

    /** Change une information contrôlée d'une structure vérifiée, qui repasse en attente de vérification. */
    public function identity(ChangeIdentityRequest $request, ChangeOrganizationIdentity $change): OrganizationDetailResource
    {
        return new OrganizationDetailResource($change->handle($request->user()->currentOrganization(), $request->user(), $request->validated()));
    }

    /** Corrige et renvoie une structure refusée. */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function resubmit(ResubmitRequest $request, ResubmitOrganization $resubmit): OrganizationDetailResource
    {
        return new OrganizationDetailResource($resubmit->handle($request->user()->currentOrganization(), $request->user(), $request->validated()));
    }

    /** Quitte la structure. Sans autre structure, tous les jetons du compte sont révoqués. */
    public function leave(Request $request, LeaveOrganization $leave): Response
    {
        $leave->handle($request->user()->currentOrganization(), $request->user());

        return response()->noContent();
    }
}
