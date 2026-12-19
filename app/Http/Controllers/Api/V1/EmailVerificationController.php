<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Account\CorrectUnverifiedEmail;
use App\Actions\Account\SendEmailVerification;
use App\Actions\Account\VerifyEmailWithCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\VerifyEmailCodeRequest;
use App\Http\Requests\Shared\CorrectEmailRequest;
use App\Http\Resources\V1\MeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    /** Vérifie l'e-mail avec le code à 6 chiffres. */
    public function verify(VerifyEmailCodeRequest $request, VerifyEmailWithCode $verify): MeResource
    {
        $verify->handle($request->user(), $request->validated('code'));

        return new MeResource($request->user());
    }

    /** Corrige l'adresse tant qu'elle n'est pas vérifiée, et envoie un code à la nouvelle. */
    public function update(CorrectEmailRequest $request, CorrectUnverifiedEmail $correct): MeResource
    {
        return new MeResource($correct->handle($request->user(), $request->validated('email'), codeRequired: true));
    }

    /** Envoie un nouveau code. */
    public function resend(Request $request, SendEmailVerification $send): JsonResponse
    {
        $send->handle($request->user(), codeRequired: true);

        return response()->json(['message' => __('domain.verification_sent')], 202);
    }
}
