<?php

namespace App\Providers;

use App\View\Composers\Portail\ShipperComposer;
use App\View\Composers\Portail\SiteComposer;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/** Vues du portail web (séparé d'AppServiceProvider, partagé entre les agents). */
class PortailServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SiteComposer::class);
    }

    public function boot(): void
    {
        View::composer(['components.portail.sidebar', 'components.portail.topbar'], ShipperComposer::class);
        View::composer(['components.portail.header', 'components.portail.footer', 'portail.home', 'portail.help', 'portail.services.show'], SiteComposer::class);
    }
}
