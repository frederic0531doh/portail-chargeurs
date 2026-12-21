<?php

namespace App\Http\Controllers\Portail;

use App\Http\Controllers\Controller;
use App\Support\Convoy\ConvoyShareLink;
use Illuminate\Http\Response;

class TrackingController extends Controller
{
    /**
     * Suivi partagé d'un convoi (lien de ShareConvoy), ouvert par un tiers sans compte. Seul ce que renvoie
     * ConvoyShareLink::find() est montré. Lien falsifié, expiré ou convoi annulé : même page, en 404.
     */
    public function __invoke(string $token): Response
    {
        $convoy = ConvoyShareLink::find($token);

        return response()->view('portail.track', ['convoy' => $convoy], $convoy ? 200 : 404)->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
