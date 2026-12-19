<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Account\RegisterDevice;
use App\Enums\DevicePlatform;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\DestroyDeviceRequest;
use App\Http\Requests\Api\V1\StoreDeviceRequest;
use Illuminate\Http\Response;

class DeviceController extends Controller
{
    /** Enregistre ou met à jour le jeton push de l'appareil. */
    public function store(StoreDeviceRequest $request, RegisterDevice $register): Response
    {
        $register->handle(
            $request->user(),
            $request->enum('platform', DevicePlatform::class),
            $request->validated('push_token'),
            $request->validated('app_version'),
        );

        return response()->noContent();
    }

    /** Retire l'appareil. Sans effet si le jeton push n'appartient pas à l'utilisateur. */
    public function destroy(DestroyDeviceRequest $request): Response
    {
        $request->user()->devices()->where('push_token', $request->validated('push_token'))->delete();

        return response()->noContent();
    }
}
