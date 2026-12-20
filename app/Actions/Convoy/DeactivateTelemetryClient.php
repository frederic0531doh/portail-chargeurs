<?php

namespace App\Actions\Convoy;

use App\Models\ApiClient;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Le jeton du client est aussitôt refusé ; les positions déjà reçues restent. */
class DeactivateTelemetryClient
{
    public function handle(ApiClient $client, User $by): ApiClient
    {
        Gate::forUser($by)->authorize('deactivate', $client);

        if ($client->is_active) {
            $client->forceFill(['is_active' => false])->save();
            $client->logActivity('api_client.deactivated', by: $by);
        }

        return $client;
    }
}
