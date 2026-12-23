<?php

namespace App\Console\Commands;

use App\Actions\ShipperCard\ExpireShipperCards;
use App\Actions\ShipperCard\RemindShipperCardRenewals;
use Illuminate\Console\Command;

/** Planifiée chaque jour (routes/console.php) : échéances des cartes du chargeur, puis rappels J-60, J-30 et J-7. */
class ShipperCardsCommand extends Command
{
    protected $signature = 'portail:shipper-cards';

    protected $description = 'Fait passer les cartes du chargeur à « À renouveler » puis « Expirée », et envoie les rappels de renouvellement.';

    public function handle(ExpireShipperCards $expire, RemindShipperCardRenewals $remind): int
    {
        $count = $expire->handle();
        $reminders = $remind->handle();
        $this->info("Cartes à renouveler : {$count['expiring']} ; cartes expirées : {$count['expired']} ; rappels envoyés : {$reminders}.");

        return self::SUCCESS;
    }
}
