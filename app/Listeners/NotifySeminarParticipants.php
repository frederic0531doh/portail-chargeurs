<?php

namespace App\Listeners;

use App\Enums\OrganizationRole;
use App\Events\SeminarRegistrationChanged;
use App\Notifications\Seminar\SeminarParticipantMessage;
use App\Notifications\Seminar\SeminarRegistrationUpdated;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Étapes d'une inscription : à la personne qui a inscrit (ou, si elle n'est plus membre active, aux titulaires et
 * gestionnaires actifs), et par e-mail au participant quand son adresse est différente.
 */
class NotifySeminarParticipants
{
    public function handle(SeminarRegistrationChanged $event): void
    {
        if ($event->change === SeminarRegistrationChanged::ATTENDED) {
            return; // l'attestation, une fois prête, fait l'objet de sa propre notification
        }

        $registration = $event->registration->loadMissing(['session', 'organization']);
        $members = $registration->organization->members()->where('is_active', true)->get();
        $recipients = $members->where('id', $registration->user_id);

        if ($recipients->isEmpty()) {
            $recipients = $members->filter(fn ($member) => $member->membership->role !== OrganizationRole::Agent);
        }

        $message = $registration->withoutRelations();
        Notification::send($recipients, new SeminarRegistrationUpdated($message, $event->change, $event->reason));

        if (! $recipients->contains(fn ($user) => Str::lower($user->email) === $registration->participant_email)) {
            Notification::route('mail', $registration->participant_email)
                ->notify(new SeminarParticipantMessage($message, $event->change, $event->reason));
        }
    }
}
