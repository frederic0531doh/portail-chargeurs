<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Account\AuthenticateUser;
use App\Actions\Account\IssueAccessToken;
use App\Actions\Account\RecordLogin;
use App\Actions\Account\RegisterShipper;
use App\Enums\UserType;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\V1\OrganizationResource;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private IssueAccessToken $issueToken) {}

    /**
     * Inscription : compte, structure « pending » et jeton de l'appareil. Un code est envoyé par e-mail.
     *
     * @unauthenticated
     */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function register(RegisterRequest $request, RegisterShipper $register): JsonResponse
    {
        $user = $register->handle($request->validated(), app()->getLocale());
        event(new Registered($user));

        return $this->tokenResponse($user, $request->validated('device_name'), 201);
    }

    /**
     * Connexion : un jeton par appareil, qui remplace le précédent du même nom.
     *
     * @unauthenticated
     */
    public function login(LoginRequest $request, AuthenticateUser $authenticate, RecordLogin $recordLogin): JsonResponse
    {
        $user = $authenticate->handle($request->validated('login'), $request->validated('password'), UserType::Shipper);

        if (! $user) {
            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }

        // Le jeton ne doit pas contourner la double authentification activée sur le web.
        if ($user->hasEnabledTwoFactorAuthentication()) {
            throw new PortailException(403, 'auth.two_factor_required', __('domain.two_factor_required'));
        }

        $recordLogin->handle($user);

        return $this->tokenResponse($user, $request->validated('device_name'));
    }

    /** Révoque le jeton courant et oublie l'appareil. */
    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function tokenResponse(User $user, string $deviceName, int $status = 200): JsonResponse
    {
        $token = $this->issueToken->handle($user, $deviceName);
        $organization = $user->currentOrganization();

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at->toIso8601String(),
            'user' => new UserResource($user),
            'organization' => $organization ? new OrganizationResource($organization) : null,
        ], $status);
    }
}
