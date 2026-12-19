<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Account\ChangePassword;
use App\Actions\Account\UpdateProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateMeRequest;
use App\Http\Requests\Api\V1\UpdatePasswordRequest;
use App\Http\Resources\V1\MeResource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MeController extends Controller
{
    /** Utilisateur, structure active, rôle et droits. */
    public function show(Request $request): MeResource
    {
        return new MeResource($request->user());
    }

    /** Nom, téléphone, langue. */
    public function update(UpdateMeRequest $request, UpdateProfile $update): MeResource
    {
        return new MeResource($update->handle($request->user(), $request->validated()));
    }

    /** Change le mot de passe ; seul l'appareil courant reste connecté. */
    public function password(UpdatePasswordRequest $request, ChangePassword $change): Response
    {
        $change->handle($request->user(), $request->validated('password'), $request->user()->currentAccessToken()->getKey());

        return response()->noContent();
    }
}
