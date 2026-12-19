<?php

namespace App\Listeners;

use App\Enums\BscStatus;
use App\Events\BscStatusChanged;
use App\Jobs\Bsc\GenerateBscPdfJob;
use App\Jobs\Bsc\TransmitBscToGuceJob;

/** BSC validé : PDF et transmission au GUCE, chacun dans la file d'attente. */
class DeliverValidatedBsc
{
    public function handle(BscStatusChanged $event): void
    {
        if ($event->status === BscStatus::Validated) {
            GenerateBscPdfJob::start($event->bsc);
            TransmitBscToGuceJob::start($event->bsc);
        }
    }
}
