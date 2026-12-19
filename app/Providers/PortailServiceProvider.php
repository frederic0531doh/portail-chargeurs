<?php

namespace App\Providers;

use App\View\Composers\Portail\ShipperComposer;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/** Vues du portail web (séparé d'AppServiceProvider, partagé entre les agents). */
class PortailServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        View::composer(['components.portail.sidebar', 'components.portail.topbar'], ShipperComposer::class);
    }
}
