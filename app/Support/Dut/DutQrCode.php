<?php

namespace App\Support\Dut;

use App\Models\DutDocument;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** QR code de l'adresse de vérification, avec la bibliothèque installée par Fortify. */
final class DutQrCode
{
    /** Image à placer dans `src` (PDF et pages web), ou null avant l'émission. */
    public static function dataUri(DutDocument $dut): ?string
    {
        $url = $dut->verificationUrl();

        return $url === null ? null : 'data:image/svg+xml;base64,'.base64_encode(
            (new Writer(new ImageRenderer(new RendererStyle(240, 4), new SvgImageBackEnd)))->writeString($url),
        );
    }
}
