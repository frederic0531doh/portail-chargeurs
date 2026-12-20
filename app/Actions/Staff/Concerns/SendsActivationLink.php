<?php

namespace App\Actions\Staff\Concerns;

use App\Models\User;
use App\Notifications\Staff\StaffActivationLink;
use App\Support\PasswordLinks;
use Illuminate\Support\Facades\Password;

trait SendsActivationLink
{
    /** Nouveau lien, qui remplace le précédent, envoyé par e-mail seulement : jamais rendu au super administrateur. */
    private function sendActivationLink(User $agent): void
    {
        PasswordLinks::cancel($agent);
        $agent->notify(new StaffActivationLink(Password::broker(PasswordLinks::ACTIVATION)->createToken($agent)));
    }
}
