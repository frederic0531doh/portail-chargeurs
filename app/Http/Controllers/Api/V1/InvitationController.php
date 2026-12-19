<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Account\IssueAccessToken;
use App\Actions\Account\RecordLogin;
use App\Actions\Organization\AcceptInvitation;
use App\Actions\Organization\RegisterInvitedMember;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\InvitationTokenRequest;
use App\Http\Requests\Api\V1\Organization\RegisterInvitedMemberRequest;
use App\Http\Resources\V1\MeResource;
use App\Http\Resources\V1\OrganizationResource;
use App\Http\Resources\V1\UserResource;
use App\Models\OrganizationInvitation;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Http\JsonResponse;

/** Réponse à une invitation. Un lien inconnu, expiré, annulé ou déjà utilisé donne toujours la même erreur. */
class InvitationController extends Controller
{
    /**
     * Invitation correspondant au jeton du lien reçu par e-mail.
     *
     * @unauthenticated
     */
    public function preview(InvitationTokenRequest $request): JsonResponse
    {
        $invitation = OrganizationInvitation::findOpen($request->validated('token'))
            ?? throw ActionRefused::because('invitation.invalid', status: 404);

        return response()->json(['data' => [
            'organization' => $invitation->organization->legal_name,
            'email' => $invitation->email,
            'role' => $invitation->role->value,
            'role_label' => $invitation->role->label(),
            'expires_at' => $invitation->expires_at->toIso8601String(),
            'account_exists' => $invitation->hasAccount(),
        ]]);
    }

    /** Accepte avec le compte connecté, dont l'adresse doit être celle de l'invitation. */
    public function accept(InvitationTokenRequest $request, AcceptInvitation $accept): MeResource
    {
        $accept->handle($request->validated('token'), $request->user());

        return new MeResource($request->user());
    }

    /**
     * Crée le compte de l'adresse invitée, rejoint la structure et ouvre l'accès de l'appareil.
     *
     * @unauthenticated
     */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function register(RegisterInvitedMemberRequest $request, RegisterInvitedMember $register, IssueAccessToken $issueToken, RecordLogin $recordLogin): JsonResponse
    {
        $user = $register->handle($request->validated('token'), $request->validated(), app()->getLocale());
        $recordLogin->handle($user);
        $token = $issueToken->handle($user, $request->validated('device_name'));

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at->toIso8601String(),
            'user' => new UserResource($user),
            'organization' => new OrganizationResource($user->currentOrganization()),
        ], 201);
    }
}
