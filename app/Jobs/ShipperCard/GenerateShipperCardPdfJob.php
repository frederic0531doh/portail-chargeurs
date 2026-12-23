<?php

namespace App\Jobs\ShipperCard;

use App\Actions\ShipperCard\GenerateShipperCardPdf;
use App\Models\ShipperCard;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GenerateShipperCardPdfJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> secondes entre deux tentatives */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public ShipperCard $card, public bool $force = false) {}

    /** Mise en file : une panne de la file ou du PDF ne défait jamais l'émission ni le renouvellement. */
    public static function start(ShipperCard $card, bool $force = false): void
    {
        rescue(fn () => app(Dispatcher::class)->dispatch((new self($card->withoutRelations(), $force))->afterCommit()));
    }

    public function handle(GenerateShipperCardPdf $generate): void
    {
        $generate->handle($this->card, $this->force);
    }

    public function failed(?Throwable $e): void
    {
        $this->card->logActivity('shipper_card.pdf_failed');
    }
}
