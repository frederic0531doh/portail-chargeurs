<?php

namespace App\Services\Guce;

use App\Exceptions\ConnectorUnavailable;
use App\Models\BscRequest;
use RuntimeException;

/** Développement et tests : n'envoie rien et ne donne aucune référence. */
class FakeGuceClient implements GuceClient
{
    /** @var list<string> références des BSC présentés */
    public array $transmitted = [];

    public bool $down = false;

    public function __construct()
    {
        ConnectorUnavailable::ifProduction('guce');
    }

    public function transmit(BscRequest $bsc): GuceReceipt
    {
        ConnectorUnavailable::ifProduction('guce');

        if ($this->down) {
            throw new RuntimeException('GUCE simulé en panne.');
        }

        $this->transmitted[] = $bsc->reference;

        return new GuceReceipt(reference: null, simulated: true);
    }
}
