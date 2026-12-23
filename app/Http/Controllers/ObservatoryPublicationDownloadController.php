<?php

namespace App\Http\Controllers;

use App\Models\ObservatoryPublication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Téléchargement d'une publication de l'Observatoire sur le portail (docs/portail/domaine.md, « Règles de
 * l'Observatoire »). Réservée et visiteur : page de connexion ; sinon, illisible : 404, comme une publication inconnue.
 */
class ObservatoryPublicationDownloadController extends Controller
{
    public function __invoke(Request $request, ObservatoryPublication $publication): StreamedResponse|RedirectResponse
    {
        $user = $request->user();

        if ($user === null && ! $publication->is_public && $publication->is_published && $publication->published_at?->lte(now())) {
            return redirect()->guest(route('login'));
        }

        Gate::forUser($user)->authorize('view', $publication);

        return $publication->download();
    }
}
