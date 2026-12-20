<?php

namespace App\Actions\Staff\Concerns;

use App\Models\User;
use App\Notifications\Staff\StaffActivationLink;
use Illuminate\Support\Facades\Password;

trait SendsActivationLink
{
    /** Nouveau lien, qui remplace le précédent, envoyé par e-mail seulement : jamais rendu au super administrateur. */
    private function sendActivationLink(User $agent): void
    {
        $agent->notify(new StaffActivationLink(Password::broker(config('fortify.passwords'))->createToken($agent)));
    }
}
