<?php

namespace App\Providers;

use App\View\Composers\Portail\ShipperComposer;
use App\View\Composers\Portail\SiteComposer;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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

        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler) {
            $handler->renderable($this->returnToUpload(...));
        });
    }

    /**
     * Pièce de BSC plus lourde que `post_max_size` : PHP vide la requête et Laravel la refuse avant d'ouvrir la session et
     * de lire la langue. Retour au formulaire, qui affiche l'erreur sous le champ.
     */
    private function returnToUpload(PostTooLargeException $e, Request $request): ?RedirectResponse
    {
        return preg_match('~^(en/)?espace/bsc/[0-9a-f-]{36}/pieces$~i', $request->decodedPath())
            ? new RedirectResponse(Str::beforeLast($request->url(), '/pieces').'/etape/3?fichier=trop-lourd')
            : null;
    }
}
