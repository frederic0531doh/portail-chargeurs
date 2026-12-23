<?php

namespace App\Listeners;

use App\Events\ShipperCardChanged;
use App\Jobs\ShipperCard\GenerateShipperCardPdfJob;

/** Nouveau titre (émission, renouvellement) : PDF préparé en file. */
class PrepareShipperCardPdf
{
    public function handle(ShipperCardChanged $event): void
    {
        if (in_array($event->change, [ShipperCardChanged::ISSUED, ShipperCardChanged::RENEWED], true)) {
            GenerateShipperCardPdfJob::start($event->card);
        }
    }
}
