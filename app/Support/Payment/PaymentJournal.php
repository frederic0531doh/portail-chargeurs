<?php

namespace App\Support\Payment;

use App\Models\ActivityLog;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Collection;

/**
 * Événements d'un paiement, dans l'ordre : création, résultats du prestataire (confirmation, échec, refus annoncé),
 * annulation, remboursement. Lus dans `activity_logs` (aucun texte libre n'y figure).
 */
final class PaymentJournal
{
    /** @return Collection<int, ActivityLog> */
    public static function for(Payment $payment): Collection
    {
        return ActivityLog::query()->whereMorphedTo('subject', $payment)->where('action', 'like', 'payment.%')
            ->with('user:id,name,type')->orderBy('id')->get();
    }
}
