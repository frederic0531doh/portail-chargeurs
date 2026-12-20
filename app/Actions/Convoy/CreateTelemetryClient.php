<?php

namespace App\Actions\Convoy;

use App\Enums\ApiClientKind;
use App\Models\ApiClient;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Client de télématique autorisé à envoyer des positions (`POST /api/v1/telemetry/positions`). Le jeton en clair est
 * rendu une seule fois ; seule son empreinte est gardée. Il n'est jamais inscrit au journal.
 */
class CreateTelemetryClient
{
    /** @return array{0: ApiClient, 1: string} client et jeton en clair */
    public function handle(string $name, ?User $by): array
    {
        if ($by !== null) {
            Gate::forUser($by)->authorize('create', ApiClient::class);
        }

        $name = Validator::make(['name' => trim($name)], ['name' => ['required', 'string', 'max:255']])->validate()['name'];
        $token = Str::random(64);

        $client = new ApiClient(['name' => $name, 'kind' => ApiClientKind::Telemetry]);
        $client->forceFill(['token_hash' => ApiClient::hashToken($token), 'is_active' => true])->save();
        $client->logActivity('api_client.created', ['kind' => ApiClientKind::Telemetry->value], $by);

        return [$client, $token];
    }
}
