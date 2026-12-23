<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Purges quotidiennes : jetons d'API expirés, clés d'idempotence, codes à usage unique, jetons de réinitialisation.
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('model:prune')->daily();
Schedule::command('auth:clear-resets')->daily();
Schedule::command('auth:clear-resets staff_activation')->daily();

// Bourse de Fret : offres arrivées à leur date de clôture, camions dont la disponibilité est passée.
Schedule::command('portail:expire-freight')->everyFiveMinutes()->withoutOverlapping();

// Cartes du chargeur : échéances (J-60, échéance passée) et rappels J-60, J-30, J-7, chaque matin à Abidjan.
Schedule::command('portail:shipper-cards')->dailyAt('07:00')->timezone('Africa/Abidjan')->withoutOverlapping();

// Séminaires : rappel de la veille aux participants confirmés, chaque matin à Abidjan.
Schedule::command('portail:seminar-reminders')->dailyAt('08:00')->timezone('Africa/Abidjan')->withoutOverlapping();

// Assistance : tickets résolus sans réponse du demandeur depuis portail.tickets.auto_close_days, chaque matin à Abidjan.
Schedule::command('portail:close-tickets')->dailyAt('06:00')->timezone('Africa/Abidjan')->withoutOverlapping();
