<?php

namespace App\Jobs\Bsc;

use App\Actions\Bsc\GenerateBscPdf;
use App\Models\BscRequest;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GenerateBscPdfJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> secondes entre deux tentatives */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public BscRequest $bsc) {}

    /** Mise en file : une panne de la file ou du PDF ne défait jamais la validation. */
    public static function start(BscRequest $bsc): void
    {
        rescue(fn () => app(Dispatcher::class)->dispatch((new self($bsc->withoutRelations()))->afterCommit()));
    }

    public function handle(GenerateBscPdf $generate): void
    {
        $generate->handle($this->bsc);
    }

    public function failed(?Throwable $e): void
    {
        $this->bsc->logActivity('bsc_request.pdf_failed');
    }
}
