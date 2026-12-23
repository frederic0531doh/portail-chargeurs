<?php

namespace App\Support\Seminar;

use App\Actions\Seminar\CancelSeminarRegistration;
use App\Models\Organization;
use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use App\Models\User;
use App\Support\Payment\PaymentRefunds;
use Illuminate\Support\Facades\Gate;

/**
 * Boutons proposés au chargeur : droit donné par la policy et état de la session ou de l'inscription. Bloc `actions` de
 * l'API, et écrans du portail. Chaque action refait ces contrôles.
 */
final class RegistrationAbilities
{
    /** @return array{can_cancel: bool, can_pay: bool, can_download_certificate: bool} */
    public static function for(?User $user, SeminarRegistration $registration): array
    {
        $gate = Gate::forUser($user);

        return [
            'can_cancel' => in_array($registration->status, CancelSeminarRegistration::FROM, true)
                && ! CancelSeminarRegistration::pastDeadline($registration) && ! $registration->hasConfirmedPayment()
                && $gate->allows('cancel', $registration),
            'can_pay' => $registration->amountDue() !== null && ! $registration->hasConfirmedPayment() && ! PaymentRefunds::blocks($registration) && $gate->allows('pay', $registration),
            'can_download_certificate' => $registration->hasCertificate() && $gate->allows('downloadCertificate', $registration),
        ];
    }

    /** Inscription possible pour la structure : droit et session ouverte, places non vérifiées (refusées à l'envoi). */
    public static function canRegister(?User $user, ?Organization $organization, SeminarSession $session): bool
    {
        return $user !== null && $organization !== null && $session->acceptsRegistrations() && $session->seatsLeft() !== 0
            && Gate::forUser($user)->allows('create', [SeminarRegistration::class, $organization]);
    }
}
