<?php

namespace App\Actions\Convoy;

use App\Exceptions\ActionRefused;
use App\Models\Convoy;
use App\Models\User;
use App\Support\Convoy\ConvoyShareLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/** Lien de suivi temporaire, pour un convoi non terminé. Le jeton n'est jamais inscrit au journal. */
class ShareConvoy
{
    /** @return array{token: string, url: string, expires_at: CarbonImmutable} */
    public function handle(Convoy $convoy, User $by): array
    {
        Gate::forUser($by)->authorize('share', $convoy);

        if (! $convoy->isActive()) {
            throw ActionRefused::because('convoy.not_shareable', ['status' => $convoy->status->label()]);
        }

        $link = ConvoyShareLink::create($convoy);
        $convoy->logActivity('convoy.shared', ['expires_at' => $link['expires_at']->toIso8601String()], $by);

        return $link;
    }
}
