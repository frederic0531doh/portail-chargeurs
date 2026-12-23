<?php

namespace App\Providers;

use App\Http\Controllers\Portail\Support\UploadLimit;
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
        View::composer(['components.portail.header', 'components.portail.footer', 'portail.home', 'portail.help', 'portail.services.show', 'portail.app.tickets.aside', 'portail.help.ticket', 'portail.help.ticket-expired'], SiteComposer::class);

        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler) {
            $handler->renderable($this->returnToUpload(...));
        });
    }

    /**
     * Pièce plus lourde que `post_max_size` : PHP vide la requête et Laravel la refuse avant d'ouvrir la session et de lire
     * la langue. Retour au formulaire, qui affiche l'erreur sous le champ (UploadLimit::shareRefusal).
     */
    private function returnToUpload(PostTooLargeException $e, Request $request): ?RedirectResponse
    {
        $uuid = '[0-9a-f-]{36}';
        $path = $request->decodedPath();

        if (preg_match("~^(en/)?espace/bsc/{$uuid}/pieces$~i", $path)) {
            return new RedirectResponse(Str::beforeLast($request->url(), '/pieces').'/etape/3?'.UploadLimit::REFUSED);
        }

        if (preg_match("~^(en/)?espace/structure/{$uuid}/pieces(/(?<piece>{$uuid})/remplacement)?$~i", $path, $found)) {
            $replaced = isset($found['piece']) ? '&piece='.$found['piece'] : '';

            return new RedirectResponse(Str::before($request->url(), '/structure/').'/structure?'.UploadLimit::REFUSED.$replaced);
        }

        return null;
    }
}
