<?php

namespace App\Listeners;

use App\Enums\DutStatus;
use App\Events\DutStatusChanged;
use App\Jobs\Dut\GenerateDutPdfJob;

class PrepareDutPdf
{
    public function handle(DutStatusChanged $event): void
    {
        if ($event->status === DutStatus::Issued) {
            GenerateDutPdfJob::start($event->dut);
        }
    }
}
