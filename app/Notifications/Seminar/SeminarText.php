<?php

namespace App\Notifications\Seminar;

use App\Models\SeminarRegistration;

/** Textes des notifications d'une inscription : lang/{fr,en}/notifications.php, `seminar.<étape>.<partie>`. */
final class SeminarText
{
    public static function for(SeminarRegistration $registration, string $change, string $part): string
    {
        $session = $registration->session()->first();

        return __("notifications.seminar.{$change}.{$part}", [
            'title' => (string) $session?->t('title'),
            'reference' => (string) $registration->reference,
            'date' => $session?->starts_at?->clone()->tz(config('portail.timezone'))->format('d/m/Y H:i') ?? '',
            'city' => (string) $session?->city,
        ]);
    }
}
