<?php

namespace App\Actions\Seminar;

use App\Actions\Seminar\Concerns\LocksSeminar;
use App\Enums\SeminarRegistrationStatus;
use App\Events\SeminarRegistrationChanged;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\SeminarRegistration;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * pending ou confirmed → cancelled par le chargeur (titulaire ou gestionnaire), jusqu'à `portail.seminars.cancellation_hours`
 * avant le début de la session. Une inscription payée ne s'annule pas en ligne : l'OIC s'en charge.
 */
class CancelSeminarRegistration
{
    use LocksSeminar;

    /** Statuts depuis lesquels le chargeur annule. */
    public const FROM = [SeminarRegistrationStatus::Pending, SeminarRegistrationStatus::Confirmed];

    public function handle(SeminarRegistration $registration, User $user): SeminarRegistration
    {
        return DB::transaction(function () use ($registration, $user) {
            $this->lockRegistrationAs($user, 'cancel', $registration);

            if (! in_array($registration->status, self::FROM, true)) {
                throw new InvalidTransition($registration, $registration->status, SeminarRegistrationStatus::Cancelled);
            }

            if (self::pastDeadline($registration)) {
                throw ActionRefused::because('seminar.cancellation_closed');
            }

            if ($registration->hasConfirmedPayment()) {
                throw ActionRefused::because('payment.already_paid');
            }

            $registration->transitionTo(SeminarRegistrationStatus::Cancelled, $user, attributes: ['cancelled_at' => now()]);
            SeminarRegistrationChanged::dispatch($registration, SeminarRegistrationChanged::CANCELLED);

            return $registration;
        });
    }

    /** La limite d'annulation par le chargeur est passée (session sans date : aucune limite). */
    public static function pastDeadline(SeminarRegistration $registration): bool
    {
        $deadline = $registration->session->cancellationDeadline();

        return $deadline !== null && $deadline->lte(now());
    }
}
