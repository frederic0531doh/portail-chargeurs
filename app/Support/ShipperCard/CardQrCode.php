<?php

namespace App\Support\ShipperCard;

use App\Models\ShipperCard;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** QR code de l'adresse de vérification de la carte, avec la bibliothèque installée par Fortify (comme le DUT). */
final class CardQrCode
{
    /** Image à placer dans `src` (PDF et pages web), ou null avant l'émission. */
    public static function dataUri(ShipperCard $card): ?string
    {
        $url = $card->verificationUrl();

        return $url === null ? null : 'data:image/svg+xml;base64,'.base64_encode(
            (new Writer(new ImageRenderer(new RendererStyle(240, 4), new SvgImageBackEnd)))->writeString($url),
        );
    }
}
