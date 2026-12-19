<?php

namespace App\Jobs\Bsc;

use App\Actions\Bsc\TransmitBscToGuce;
use App\Models\BscRequest;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class TransmitBscToGuceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> secondes entre deux tentatives */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public BscRequest $bsc) {}

    /** Mise en file : une panne de la file ou du GUCE ne défait jamais la validation. */
    public static function start(BscRequest $bsc): void
    {
        rescue(
            fn () => app(Dispatcher::class)->dispatch((new self($bsc->withoutRelations()))->afterCommit()),
            fn () => app(TransmitBscToGuce::class)->failed($bsc),
        );
    }

    public function handle(TransmitBscToGuce $transmit): void
    {
        $transmit->handle($this->bsc);
    }

    public function failed(?Throwable $e): void
    {
        app(TransmitBscToGuce::class)->failed($this->bsc);
    }
}
