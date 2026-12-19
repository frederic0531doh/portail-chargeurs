<?php

namespace App\Actions\Account;

use App\Enums\DevicePlatform;
use App\Models\Device;
use App\Models\User;

/** Enregistre le jeton push de l'appareil. Un appareil n'appartient qu'au dernier compte connecté. */
class RegisterDevice
{
    public function handle(User $user, DevicePlatform $platform, string $pushToken, ?string $appVersion = null): Device
    {
        $device = Device::query()->firstOrNew(['push_token' => $pushToken]);

        $device->forceFill([
            'user_id' => $user->getKey(),
            'access_token_id' => $user->currentAccessToken()?->getKey(),
            'platform' => $platform,
            'app_version' => $appVersion,
            'last_seen_at' => now(),
        ])->save();

        return $device;
    }
}
