<?php

namespace App\Listeners;

use App\Events\PaymentConfirmed;
use App\Jobs\Payment\GeneratePaymentReceiptJob;

class PreparePaymentReceipt
{
    public function handle(PaymentConfirmed $event): void
    {
        GeneratePaymentReceiptJob::start($event->payment);
    }
}
