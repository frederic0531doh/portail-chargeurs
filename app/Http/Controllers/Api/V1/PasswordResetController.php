<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Account\ResetPasswordWithCode;
use App\Actions\Account\SendPasswordResetCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ForgotPasswordRequest;
use App\Http\Requests\Api\V1\ResetPasswordRequest;
use Illuminate\Http\JsonResponse;

class PasswordResetController extends Controller
{
    /**
     * Envoie un code par e-mail. La réponse est la même si le compte n'existe pas.
     *
     * @unauthenticated
     */
    public function store(ForgotPasswordRequest $request, SendPasswordResetCode $send): JsonResponse
    {
        $send->handle($request->validated('email'));

        return response()->json(['message' => __('domain.password_reset_sent')], 202);
    }

    /**
     * Change le mot de passe et révoque tous les jetons.
     *
     * @unauthenticated
     */
    public function update(ResetPasswordRequest $request, ResetPasswordWithCode $reset): JsonResponse
    {
        $reset->handle($request->validated('email'), $request->validated('code'), $request->validated('password'));

        return response()->json(['message' => __('domain.password_reset_done')]);
    }
}
