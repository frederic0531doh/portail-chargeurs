<?php

namespace App\Support\Admin;

use App\Enums\SeminarRegistrationStatus;
use App\Models\SeminarRegistration;

/**
 * Paiement d'une inscription à un séminaire, pour la liste des inscriptions. Sans montant (tarif [à fournir] ou nul),
 * rien n'est payé en ligne et l'agent confirme lui-même. Lit les paiements chargés (`payments`) s'ils le sont.
 */
enum RegistrationPaymentState: string
{
    case Paid = 'payee';
    case Due = 'a-payer';
    case Unpaid = 'non-payee';
    case Offline = 'sans-paiement';

    public static function of(SeminarRegistration $registration): self
    {
        return match (true) {
            ! ($registration->amount_xof > 0) => self::Offline,
            $registration->hasConfirmedPayment() => self::Paid,
            $registration->status === SeminarRegistrationStatus::Pending => self::Due,
            default => self::Unpaid,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Paid => 'Payée',
            self::Due => 'À payer',
            self::Unpaid => 'Non payée en ligne',
            self::Offline => 'Sans paiement en ligne',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Paid => 'ok',
            self::Due => 'wait',
            self::Unpaid, self::Offline => 'neutral',
        };
    }
}
