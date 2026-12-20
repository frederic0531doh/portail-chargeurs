<?php

namespace App\Http\Controllers\Portail;

use App\Http\Controllers\Controller;
use App\Support\Dut\DutVerification;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

class VerificationController extends Controller
{
    /** Jeton d'aperçu, accepté en local et dans les tests seulement. Il n'affiche jamais un document « valide ». */
    private const PREVIEW_TOKEN = 'apercu';

    /** Adresse du QR code imprimé. Un jeton inconnu a la même page, qui invite à la prudence (404). */
    public function dut(string $token): Response
    {
        $dut = DutVerification::find($token);

        return response()->view('portail.verify-dut', ['dut' => $dut], $dut ? 200 : 404)->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function card(string $token): View
    {
        // TODO portail-api : recherche par qr_token (ShipperCard). D'ici là, tout jeton est inconnu.
        abort_unless($token === self::PREVIEW_TOKEN && app()->environment('local', 'testing'), 404);

        return view('portail.verify', ['type' => 'card']);
    }
}
