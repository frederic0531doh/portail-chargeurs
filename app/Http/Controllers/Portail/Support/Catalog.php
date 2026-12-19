<?php

namespace App\Http\Controllers\Portail\Support;

use App\Models\Service;
use Illuminate\Database\Eloquent\Collection;

/** Fiches publiées, lues une seule fois par requête HTTP : accueil, en-tête, pied de page, fiche service. */
class Catalog
{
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
}
