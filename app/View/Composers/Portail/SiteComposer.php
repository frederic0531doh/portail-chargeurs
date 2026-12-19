<?php

namespace App\View\Composers\Portail;

use App\Http\Controllers\Portail\Support\Catalog;
use App\Models\Setting;
use Illuminate\View\View;

/**
 * Coordonnées et liens de l'OIC (`settings`), fiches publiées (menus) et adresse de « Mon espace », pour les vues publiques.
 * Une valeur absente vaut null : la vue affiche alors « [à fournir] » ou retire le lien.
 */
class SiteComposer
{
    /** @var array<string, mixed>|null lus une seule fois par requête (service `scoped`) */
    private ?array $settings = null;

    public function __construct(private Catalog $catalog) {}

    public function compose(View $view): void
    {
        $this->settings ??= ['contact' => Setting::get('contact'), 'links' => Setting::get('links')];

        $view->with([...$this->settings, 'published' => $this->catalog->all(), 'spaceUrl' => $this->spaceUrl()]);
    }

    /** Un agent de l'OIC n'a pas accès à l'espace chargeur : son espace est l'administration, sans préfixe de langue. */
    private function spaceUrl(): ?string
    {
        $user = request()->user();

        return match (true) {
            $user === null => null,
            $user->isShipper() => route('app.dashboard'),
            default => request()->attributes->get('portail.root', request()->root()).'/admin',
        };
    }
}
