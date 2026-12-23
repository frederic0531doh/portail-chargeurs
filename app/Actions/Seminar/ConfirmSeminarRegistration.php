<?php

namespace App\Actions\Seminar;

use App\Actions\Seminar\Concerns\LocksSeminar;
use App\Enums\SeminarRegistrationStatus;
use App\Events\SeminarRegistrationChanged;
use App\Exceptions\ActionRefused;
use App\Models\SeminarRegistration;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * pending → confirmed (agent `training_officer` ou `super_admin`). Une inscription payante se confirme par son paiement
 * (SeminarRegistration::paymentConfirmed()) : l'agent ne la confirme pas tant qu'elle n'est pas payée.
 */
class ConfirmSeminarRegistration
{
    use LocksSeminar;

    public function handle(SeminarRegistration $registration, User $agent): SeminarRegistration
    {
        return DB::transaction(function () use ($registration, $agent) {
            $this->lockRegistrationAs($agent, 'confirm', $registration);

            if ($registration->status === SeminarRegistrationStatus::Pending && $registration->amountDue() !== null) {
                throw ActionRefused::because('seminar.payment_required');
            }

            $registration->transitionTo(SeminarRegistrationStatus::Confirmed, $agent, attributes: ['confirmed_at' => now()]);
            SeminarRegistrationChanged::dispatch($registration, SeminarRegistrationChanged::CONFIRMED);

            return $registration;
        });
    }
}
