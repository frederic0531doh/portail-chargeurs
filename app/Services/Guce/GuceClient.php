<?php

namespace App\Services\Guce;

use App\Models\BscRequest;

/** Transmission d'un BSC validé au GUCE. Mode d'accès et format [à fournir] par l'OIC : FakeGuceClient seulement. */
interface GuceClient
{
    /**
     * Une même référence de BSC peut être présentée deux fois (reprise après une coupure) : le connecteur réel doit
     * le supporter. Toute erreur est signalée par une exception.
     */
    public function transmit(BscRequest $bsc): GuceReceipt;
}
