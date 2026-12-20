<?php

namespace App\View\Composers\Portail;

use App\Http\Controllers\Portail\Support\ShipperCounters;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Compteurs, utilisateur et structure active du menu latéral et de la barre supérieure. */
class ShipperComposer
{
    public function compose(View $view): void
    {
        $user = Auth::user();
        $organization = $user?->currentOrganization();
        $counters = $organization ? new ShipperCounters($user, $organization) : null;
        $name = trim((string) $user?->name);

        $view->with([
            'counters' => $counters?->menu() ?? [],
            'unread' => $counters?->notifications() ?? 0,
            'organization' => $organization,
            'organizations' => $user?->organizations ?? collect(),
            'role' => $user?->organizationRole(),
            'userName' => $name,
            'userInitials' => Str::of($name)->explode(' ')->filter()->take(2)
                ->map(fn (string $part) => Str::upper(Str::substr($part, 0, 1)))->implode(''),
        ]);
    }
}
