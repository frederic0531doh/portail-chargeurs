<?php

namespace App\Console\Commands;

use App\Actions\Ticket\CloseResolvedTickets;
use Illuminate\Console\Command;

/** Planifiée chaque jour (routes/console.php) : clôt les tickets résolus restés sans réponse du demandeur. */
class CloseTicketsCommand extends Command
{
    protected $signature = 'portail:close-tickets';

    protected $description = 'Clôt les tickets d’assistance résolus sans réponse du demandeur depuis le délai prévu.';

    public function handle(CloseResolvedTickets $close): int
    {
        $this->info('Tickets clôturés : '.$close->handle().'.');

        return self::SUCCESS;
    }
}
