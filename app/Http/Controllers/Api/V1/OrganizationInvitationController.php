<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Organization\CancelInvitation;
use App\Actions\Organization\InviteMember;
use App\Actions\Organization\ResendInvitation;
use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\InviteMemberRequest;
use App\Http\Resources\V1\OrganizationInvitationResource;
use App\Models\OrganizationInvitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Invitations de la structure active, gérées par un titulaire. */
class OrganizationInvitationController extends Controller
{
    /** Invitations sans réponse, en attente ou expirées. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $organization = $request->user()->currentOrganization();
        Gate::authorize('manageMembers', $organization);

        return OrganizationInvitationResource::collection($organization->invitations()->unanswered()->latest('id')->get());
    }

    /** Invite une adresse. La réponse est la même, que l'adresse ait un compte ou non. */
    public function store(InviteMemberRequest $request, InviteMember $invite): JsonResponse
    {
        $invitation = $invite->handle($request->user()->currentOrganization(), $request->user(), $request->validated('email'), $request->enum('role', OrganizationRole::class));

        return (new OrganizationInvitationResource($invitation))->response()->setStatusCode(201);
    }

    /** Envoie un nouveau lien ; le précédent ne fonctionne plus. */
    public function resend(Request $request, string $invitation, ResendInvitation $resend): OrganizationInvitationResource
    {
        return new OrganizationInvitationResource($resend->handle($this->invitation($request, $invitation), $request->user()));
    }

    /** Annule une invitation sans réponse. */
    public function destroy(Request $request, string $invitation, CancelInvitation $cancel): Response
    {
        $cancel->handle($this->invitation($request, $invitation), $request->user());

        return response()->noContent();
    }

    private function invitation(Request $request, string $uuid): OrganizationInvitation
    {
        $organization = $request->user()->currentOrganization();
        Gate::authorize('manageMembers', $organization);

        return $organization->invitations()->where('uuid', $uuid)->firstOrFail();
    }
}
