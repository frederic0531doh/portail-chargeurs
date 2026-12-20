<?php

namespace App\Jobs\Convoy;

use App\Actions\Convoy\ProcessConvoyPositions;
use App\Models\Convoy;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Traitement des nouveaux points d'un convoi. Un seul en attente par convoi : il lit tous les points arrivés jusqu'à
 * son exécution. Un lot reçu pendant le traitement en remet un en file.
 */
class ProcessConvoyPositionsJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> secondes entre deux tentatives */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public Convoy $convoy) {}

    public static function start(Convoy $convoy): void
    {
        app(Dispatcher::class)->dispatch((new self($convoy->withoutRelations()))->afterCommit());
    }

    public function uniqueId(): string
    {
        return (string) $this->convoy->getKey();
    }

    public function handle(ProcessConvoyPositions $process): void
    {
        $process->handle($this->convoy);
    }
}
