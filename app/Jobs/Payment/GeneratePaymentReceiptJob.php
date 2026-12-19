<?php

namespace App\Jobs\Payment;

use App\Actions\Payment\GeneratePaymentReceipt;
use App\Models\Payment;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GeneratePaymentReceiptJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> secondes entre deux tentatives */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public Payment $payment) {}

    /** Mise en file : une panne ne défait jamais le paiement. */
    public static function start(Payment $payment): void
    {
        rescue(fn () => app(Dispatcher::class)->dispatch((new self($payment->withoutRelations()))->afterCommit()));
    }

    public function handle(GeneratePaymentReceipt $generate): void
    {
        $generate->handle($this->payment);
    }
}
