<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Langue du portail portée par l'URL : `/services` en français, `/en/services` en anglais.
 *
 * Le préfixe `/en` est traité comme un répertoire de base : les routes ne sont déclarées qu'une
 * fois (mêmes noms) et `route()` ajoute seul le préfixe quand la page courante est en anglais.
 * L'API et l'administration ne sont pas concernées.
 */
class LocalizePortail
{
    public const PREFIXED_LOCALE = 'en';

    private const EXCLUDED = ['api', 'api/*', 'admin', 'admin/*'];

    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->decodedPath();
        $prefix = self::PREFIXED_LOCALE;

        if ($path !== $prefix && ! str_starts_with($path, $prefix.'/')) {
            if (! $request->is(self::EXCLUDED)) {
                App::setLocale('fr');
            }

            $request->attributes->set('portail.root', $request->root());

            return $next($request);
        }

        $root = $request->root();
        $localized = $this->withBasePath($request, $request->getBasePath().'/'.$prefix);

        // Pas de version anglaise de l'API ni de l'administration : la route reste introuvable.
        if ($localized->is(self::EXCLUDED)) {
            return $next($request);
        }

        App::setLocale($prefix);
        $localized->attributes->set('portail.root', $root);

        // Les fichiers publics (images, build Vite) restent à la racine, sans préfixe de langue.
        if (! config('app.asset_url')) {
            URL::useAssetOrigin($root);
        }

        return $next($localized);
    }

    private function withBasePath(Request $request, string $basePath): Request
    {
        $server = $request->server->all();
        [$uri, $query] = array_pad(explode('?', $request->getRequestUri(), 2), 2, null);

        if ($uri === $basePath) {
            $uri .= '/';
        }

        $server['REQUEST_URI'] = $uri.($query === null ? '' : '?'.$query);
        $server['SCRIPT_FILENAME'] = ($server['SCRIPT_FILENAME'] ?? '') ?: 'index.php';
        $server['SCRIPT_NAME'] = $basePath.'/'.basename($server['SCRIPT_FILENAME']);
        $server['PHP_SELF'] = $server['SCRIPT_NAME'];

        return $request->duplicate(server: $server);
    }
}
