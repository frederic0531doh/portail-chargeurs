<?php

namespace App\Http\Controllers\Portail;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class VerificationController extends Controller
{
    /** Jeton d'aperçu, accepté en local et dans les tests seulement. Il n'affiche jamais un document « valide ». */
    private const PREVIEW_TOKEN = 'apercu';

    public function dut(string $token): View
    {
        return $this->preview('dut', $token);
    }

    public function card(string $token): View
    {
        return $this->preview('card', $token);
    }

    private function preview(string $type, string $token): View
    {
        // TODO portail-api : recherche par qr_token (DutDocument, ShipperCard). D'ici là, tout jeton est inconnu.
        abort_unless($token === self::PREVIEW_TOKEN && app()->environment('local', 'testing'), 404);

        return view('portail.verify', ['type' => $type]);
    }
}
