<?php

namespace App\Console\Commands;

use App\Actions\Seminar\RemindSeminarParticipants;
use Illuminate\Console\Command;

/** Planifiée chaque jour (routes/console.php) : rappel aux inscrits confirmés d'une session qui commence le lendemain. */
class SeminarRemindersCommand extends Command
{
    protected $signature = 'portail:seminar-reminders';

    protected $description = 'Envoie le rappel de la veille aux participants confirmés des séminaires.';

    public function handle(RemindSeminarParticipants $remind): int
    {
        $this->info('Rappels envoyés : '.$remind->handle().'.');

        return self::SUCCESS;
    }
}
