<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Paiements. Consultation (`view`) : membres de la structure, et agents `finance` et `super_admin` actifs (404 sinon).
 * Lecture de l'administration, remboursement et export comptable : agents seulement. Le paiement lui-même est
 * autorisé par la policy du dossier (`pay`).
 */
class PaymentPolicy extends OrganizationOwnedPolicy
{
    protected function staffRoles(): array
    {
        return [StaffRole::Finance];
    }

    /** Liste de l'administration. */
    public function viewAny(User $user): bool
    {
        return $this->officer($user);
    }

    /** Reçu d'un paiement confirmé, même remboursé depuis (l'existence du fichier est vérifiée par l'appelant). */
    public function downloadReceipt(User $user, Payment $payment): Response
    {
        return $this->view($user, $payment);
    }

    /** Enregistrer un remboursement fait hors du portail (procédure à confirmer par l'OIC). */
    public function refund(User $user, ?Payment $payment = null): bool
    {
        return $this->officer($user);
    }

    /** Export comptable CSV. */
    public function export(User $user): bool
    {
        return $this->officer($user);
    }

    private function officer(User $user): bool
    {
        return $user->hasStaffRole(...$this->staffRoles());
    }
}
