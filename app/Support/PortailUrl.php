<?php

namespace App\Support;

use App\Http\Middleware\LocalizePortail;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Routing\UrlGenerator;

/**
 * Liens du portail web utilisables hors d'une page du portail (e-mails, files d'attente, API).
 * Base : APP_URL, jamais l'hôte de la requête ; préfixe /en selon la langue du destinataire.
 */
final class PortailUrl
{
    public static function to(string $path, string $locale): string
    {
        return self::root($locale).'/'.ltrim($path, '/');
    }

    /** @param  array<string, mixed>  $parameters */
    public static function signedRoute(string $name, array $parameters, string $locale, DateTimeInterface $expiration): string
    {
        $root = self::root($locale);
        $url = new UrlGenerator(app('router')->getRoutes(), Request::create($root));
        $url->useOrigin($root);
        $url->setKeyResolver(fn () => config('app.key'));

        return $url->temporarySignedRoute($name, $expiration, $parameters);
    }

    private static function root(string $locale): string
    {
        return rtrim((string) config('app.url'), '/').($locale === LocalizePortail::PREFIXED_LOCALE ? '/'.$locale : '');
    }
}
