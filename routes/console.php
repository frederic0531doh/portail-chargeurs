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
