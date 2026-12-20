<?php

namespace App\Jobs\Dut;

use App\Actions\Dut\GenerateDutPdf;
use App\Models\DutDocument;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GenerateDutPdfJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> secondes entre deux tentatives */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public DutDocument $dut) {}

    /** Mise en file : une panne de la file ou du PDF ne défait jamais l'émission. */
    public static function start(DutDocument $dut): void
    {
        rescue(fn () => app(Dispatcher::class)->dispatch((new self($dut->withoutRelations()))->afterCommit()));
    }

    public function handle(GenerateDutPdf $generate): void
    {
        $generate->handle($this->dut);
    }

    public function failed(?Throwable $e): void
    {
        $this->dut->logActivity('dut_document.pdf_failed');
    }
}
