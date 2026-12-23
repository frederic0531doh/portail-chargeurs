<?php

namespace App\Support\Admin;

use App\Enums\PaymentStatus;
use App\Models\ActivityLog;
use App\Support\Money;

/** Ligne du journal d'un paiement (App\Support\Payment\PaymentJournal) : libellé et détails, sans texte libre. */
final class PaymentEventLabel
{
    public static function label(ActivityLog $event): string
    {
        return match ($event->action) {
            'payment.created' => 'Paiement commencé',
            'payment.paid' => 'Paiement confirmé par le prestataire',
            'payment.failed' => 'Échec annoncé par le prestataire',
            'payment.cancelled' => 'Paiement annulé',
            'payment.refunded' => 'Passé « Remboursé »',
            'payment.refund_recorded' => 'Remboursement enregistré',
            'payment.refused' => 'Résultat du prestataire refusé (à régulariser)',
            default => $event->action,
        };
    }

    /** @return list<string> */
    public static function details(ActivityLog $event): array
    {
        $changes = $event->changes ?? [];
        $status = fn ($value) => PaymentStatus::tryFrom((string) $value)?->label() ?? (string) $value;

        return array_values(array_filter([
            isset($changes['amount_xof']) && is_int($changes['amount_xof']) ? 'Montant : '.Money::xof($changes['amount_xof']) : null,
            isset($changes['announced']) ? 'Résultat annoncé : '.$status($changes['announced']) : null,
            isset($changes['cause']) ? 'Cause : '.(string) __('domain.'.str_replace('.', '_', (string) $changes['cause'])) : null,
        ]));
    }
}
