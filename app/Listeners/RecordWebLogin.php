<?php

namespace App\Listeners;

use App\Actions\Account\RecordLogin;
use App\Models\User;
use Illuminate\Auth\Events\Login;

/** Connexions par session (portail et administration). L'API appelle RecordLogin elle-même. */
class RecordWebLogin
{
    public function __construct(private RecordLogin $recordLogin) {}

    public function handle(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->recordLogin->handle($event->user);
        }
    }
}
