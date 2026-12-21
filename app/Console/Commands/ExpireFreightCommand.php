<?php

namespace App\Console\Commands;

use App\Actions\Freight\ExpireFreightListings;
use Illuminate\Console\Command;

/** Planifiée toutes les 5 minutes (routes/console.php). */
class ExpireFreightCommand extends Command
{
    protected $signature = 'portail:expire-freight';

    protected $description = 'Fait expirer les offres de fret clôturées et les camions dont la disponibilité est passée.';

    public function handle(ExpireFreightListings $expire): int
    {
        $count = $expire->handle();
        $this->info("Offres expirées : {$count['offers']} ; annonces de camions expirées : {$count['capacities']}.");

        return self::SUCCESS;
    }
}
