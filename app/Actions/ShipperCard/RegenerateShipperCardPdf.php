<?php

namespace App\Actions\ShipperCard;

use App\Exceptions\ActionRefused;
use App\Jobs\ShipperCard\GenerateShipperCardPdfJob;
use App\Models\ShipperCard;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Un agent refait le PDF d'une carte en cours de validité : préparation échouée, fichier disparu ou modèle changé. */
class RegenerateShipperCardPdf
{
    public function handle(ShipperCard $card, User $agent): void
    {
        Gate::forUser($agent)->authorize('regeneratePdf', $card);

        if (! $card->refresh()->hasDocument()) {
            throw ActionRefused::because('shipper_card.no_document');
        }

        $card->logActivity('shipper_card.pdf_regenerated', by: $agent);
        GenerateShipperCardPdfJob::start($card, force: true);
    }
}
