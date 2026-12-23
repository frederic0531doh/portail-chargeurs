<?php

namespace App\Actions\ShipperCard;

use App\Models\ShipperCard;
use App\Support\Files\PrivateFile;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/**
 * PDF de la carte (modèle minimal provisoire), un fichier par titre émis. Sans effet si le fichier existe (sauf
 * `$force`), ou si la carte n'est plus en cours de validité.
 */
class GenerateShipperCardPdf
{
    public function handle(ShipperCard $card, bool $force = false): ShipperCard
    {
        $card->refresh();

        if (! $card->hasDocument() || (! $force && PrivateFile::exists($card->pdf_path))) {
            return $card;
        }

        $path = "shipper-cards/{$card->uuid}/carte-{$card->issued_at->format('YmdHis')}.pdf";
        $pdf = Pdf::loadView('pdf.shipper-card', ['card' => $card->load('organization')])->setOption('isFontSubsettingEnabled', true);
        Storage::disk('private')->put($path, $pdf->output());
        $card->forceFill(['pdf_path' => $path])->save();
        $card->logActivity('shipper_card.pdf_generated');

        return $card;
    }
}
