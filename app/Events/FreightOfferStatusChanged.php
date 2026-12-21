<?php

namespace App\Events;

use App\Enums\FreightOfferStatus;
use App\Models\FreightOffer;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Une seule fois par changement de statut d'une offre, après l'enregistrement. */
class FreightOfferStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public readonly FreightOfferStatus $status;

    /** @param  string|null  $reason  motif d'un retrait par l'OIC */
    public function __construct(public readonly FreightOffer $offer, public readonly FreightOfferStatus $from, public readonly ?string $reason = null)
    {
        $this->status = $offer->status;
    }
}
