<?php

namespace App\Http\Controllers\Portail;

use App\Http\Controllers\Controller;
use App\Support\Dut\DutVerification;
use App\Support\ShipperCard\CardVerification;
use Illuminate\Http\Response;

class VerificationController extends Controller
{
    /** Adresse du QR code imprimé. Un jeton inconnu a la même page, qui invite à la prudence (404). */
    public function dut(string $token): Response
    {
        $dut = DutVerification::find($token);

        return response()->view('portail.verify-dut', ['dut' => $dut], $dut ? 200 : 404)->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * QR code de la carte du chargeur : seuls les champs de CardVerification sont montrés. Un jeton inconnu a la même
     * page, qui invite à la prudence (404).
     */
    public function card(string $token): Response
    {
        $card = CardVerification::find($token);

        return response()->view('portail.verify', ['card' => $card], $card ? 200 : 404)->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
