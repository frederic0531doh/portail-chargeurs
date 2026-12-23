<?php

namespace App\Actions\Seminar;

use App\Enums\SeminarRegistrationStatus;
use App\Events\SeminarRegistrationChanged;
use App\Models\SeminarRegistration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Tâche planifiée : rappel aux inscriptions confirmées d'une session non annulée qui commence avant la fin du lendemain
 * (heure d'Abidjan). Un seul rappel par inscription (`reminded_at`) ; un passage manqué est rattrapé le jour même.
 */
class RemindSeminarParticipants
{
    /** @return int rappels envoyés */
    public function handle(): int
    {
        $limit = now(config('portail.timezone'))->addDay()->endOfDay()->utc();
        $sent = 0;

        SeminarRegistration::query()->where('status', SeminarRegistrationStatus::Confirmed)->whereNull('reminded_at')
            ->whereHas('session', fn (Builder $query) => $query->whereNull('cancelled_at')
                ->where('starts_at', '>', now())->where('starts_at', '<=', $limit))
            ->lazyById()->each(function (SeminarRegistration $registration) use (&$sent) {
                // Écriture conditionnelle : deux passages simultanés n'envoient qu'un rappel.
                $claimed = DB::transaction(fn () => SeminarRegistration::query()->whereKey($registration->getKey())
                    ->where('status', SeminarRegistrationStatus::Confirmed)->whereNull('reminded_at')
                    ->update(['reminded_at' => now()]));

                if ($claimed === 0) {
                    return;
                }

                $registration->logActivity('seminar_registration.reminder_sent');
                SeminarRegistrationChanged::dispatch($registration, SeminarRegistrationChanged::REMINDER);
                $sent++;
            });

        return $sent;
    }
}
