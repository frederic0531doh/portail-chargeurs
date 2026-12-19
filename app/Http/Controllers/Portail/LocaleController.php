<?php

namespace App\Http\Controllers\Portail;

use App\Http\Controllers\Controller;
use App\Http\Middleware\LocalizePortail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    /** Renvoie vers la même page dans l'autre langue (`retour` = chemin interne, sans préfixe de langue). */
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        $back = $request->query('retour');

        // Chemin interne uniquement : jamais de redirection vers un autre site.
        if (! is_string($back) || ! preg_match('#^/(?![/\\\\])[^\\\\\x00-\x20]*$#D', $back)) {
            $back = '/';
        }

        $root = $request->attributes->get('portail.root', $request->root());
        $prefix = $locale === LocalizePortail::PREFIXED_LOCALE ? '/'.$locale : '';

        // TODO portail-api : enregistrer aussi le choix dans users.locale (notifications, e-mails).
        return redirect()->to($root.$prefix.$back);
    }
}
