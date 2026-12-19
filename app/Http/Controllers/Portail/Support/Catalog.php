<?php

namespace App\Http\Controllers\Portail\Support;

use App\Models\Faq;
use App\Models\Service;
use Illuminate\Database\Eloquent\Collection;

/** Fiches publiées, lues une seule fois par requête HTTP : accueil, en-tête, pied de page, fiche service. */
class Catalog
{
    /** Noms courts des menus (lang/{fr,en}/portail.php, `services`). À défaut, le titre de la fiche. */
    public const NAMES = [
        'bsc' => 'bsc', 'dut' => 'dut', 'fret' => 'fret', 'geolocalisation' => 'geo_long', 'sysanev' => 'sysanev',
        'parcs' => 'parc', 'entrepot-sous-douane' => 'erd_long', 'transit' => 'transit', 'escorte' => 'esc',
        'carte-chargeur' => 'carte', 'seminaires' => 'form_long', 'observatoire' => 'otl_long',
    ];

    /** Écran de l'espace chargeur pour chaque service. */
    private const SPACES = [
        'bsc' => ['app.bsc.index'],
        'dut' => ['app.dut.index'],
        'fret' => ['app.freight.index'],
        'geolocalisation' => ['app.convoys.index'],
        'parcs' => ['app.field.index', 'parcs'],
        'entrepot-sous-douane' => ['app.field.index', 'entrepot'],
        'transit' => ['app.field.index', 'transit'],
        'escorte' => ['app.field.index', 'escorte'],
        'sysanev' => ['app.card', '#sysanev'],
        'carte-chargeur' => ['app.card'],
        'seminaires' => ['app.seminars.index'],
        'observatoire' => ['app.card', '#observatoire'],
    ];

    private const KEY = 'portail.catalog';

    /** @return Collection<int, Service> */
    public function all(): Collection
    {
        $attributes = request()->attributes;

        if (! $attributes->has(self::KEY)) {
            $attributes->set(self::KEY, Service::published()->get());
        }

        return $attributes->get(self::KEY);
    }

    /** Faux pour un texte vide ou entièrement entre crochets, c'est-à-dire encore attendu de l'OIC. */
    public static function isProvided(?string $text): bool
    {
        return filled($text) && ! preg_match('/^\s*\[[^\]]*\]\s*$/u', $text);
    }

    /**
     * Vrai si la question et la réponse, dans la langue affichée, sont complètes : ni vides, ni porteuses d'un passage
     * entre crochets encore attendu de l'OIC. Seule règle d'affichage d'une question publiée sur le portail.
     */
    public static function isAnswered(Faq $faq): bool
    {
        return collect([$faq->t('question'), $faq->t('answer')])
            ->every(fn (?string $text) => filled($text) && ! preg_match('/\[[^\]]*\]/u', $text));
    }

    /** Écran du service dans l'espace chargeur, ou null s'il n'en a pas. */
    public static function spaceUrl(Service $service): ?string
    {
        if (! isset(self::SPACES[$service->slug])) {
            return null;
        }

        [$route, $parameter] = [...self::SPACES[$service->slug], null];

        return str_starts_with((string) $parameter, '#') ? route($route).$parameter : route($route, array_filter([$parameter]));
    }
}
