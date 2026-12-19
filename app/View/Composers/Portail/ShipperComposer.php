<?php

namespace App\View\Composers\Portail;

use App\Http\Controllers\Portail\Support\DemoData;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Compteurs, utilisateur et structure du menu latéral et de la barre supérieure. */
class ShipperComposer
{
    public function compose(View $view): void
    {
        $name = (string) Auth::user()?->name;

        $view->with([
            // TODO portail-api : compteurs et structure réels de l'utilisateur
            'counters' => DemoData::counters(),
            'organization' => DemoData::organization(),
            'userName' => $name,
            'userInitials' => Str::of($name)->explode(' ')->filter()->take(2)
                ->map(fn (string $part) => Str::upper(Str::substr($part, 0, 1)))->implode(''),
        ]);
    }
}
