<?php

namespace App\Actions\Seminar\Concerns;

use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Chaque action relit la session ou l'inscription sous verrou, dans sa transaction : de deux actions simultanées, une
 * seule passe. Les inscriptions d'une session se sérialisent sur la ligne de la session (places, doublons).
 */
trait LocksSeminar
{
    private function lockSession(SeminarSession $session): SeminarSession
    {
        $fresh = SeminarSession::query()->withTrashed()->lockForUpdate()->findOrFail($session->getKey());
        $session->setRawAttributes($fresh->getAttributes(), true);

        return $session->unsetRelations();
    }

    private function lockRegistration(SeminarRegistration $registration): SeminarRegistration
    {
        $fresh = SeminarRegistration::query()->lockForUpdate()->findOrFail($registration->getKey());
        $registration->setRawAttributes($fresh->getAttributes(), true);

        return $registration->unsetRelations();
    }

    /** Verrouille, puis vérifie le droit avec le compte, le rôle et la structure actuels : ils ont pu changer entre-temps. */
    private function lockRegistrationAs(User $user, string $ability, SeminarRegistration $registration): SeminarRegistration
    {
        $this->lockRegistration($registration);
        Gate::forUser($user->fresh())->authorize($ability, $registration);

        return $registration;
    }
}
