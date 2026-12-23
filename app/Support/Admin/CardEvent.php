<?php

namespace App\Support\Admin;

use App\Support\Money;

/**
 * Événements du journal (`activity_logs.action`) d'une carte du chargeur, affichés sur sa fiche. Les changements de
 * statut sont dans l'historique des statuts ; le motif de suspension n'est jamais au journal.
 */
enum CardEvent: string
{
    case Requested = 'shipper_card.requested';
    case RenewalRequested = 'shipper_card.renewal_requested';
    case Issued = 'shipper_card.issued';
    case Renewed = 'shipper_card.renewed';
    case Reactivated = 'shipper_card.reactivated';
    case RenewalClosed = 'shipper_card.renewal_closed';
    case ReminderSent = 'shipper_card.reminder_sent';
    case PdfGenerated = 'shipper_card.pdf_generated';
    case PdfFailed = 'shipper_card.pdf_failed';
    case PdfRegenerated = 'shipper_card.pdf_regenerated';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Carte demandée',
            self::RenewalRequested => 'Renouvellement demandé',
            self::Issued => 'Carte émise',
            self::Renewed => 'Carte renouvelée',
            self::Reactivated => 'Carte réactivée',
            self::RenewalClosed => 'Renouvellement demandé clos',
            self::ReminderSent => 'Rappel de renouvellement envoyé',
            self::PdfGenerated => 'PDF préparé',
            self::PdfFailed => 'Échec de la préparation du PDF',
            self::PdfRegenerated => 'PDF à refaire, demandé par un agent',
        };
    }

    /**
     * Détails lisibles des données du journal.
     *
     * @param  array<string, mixed>|null  $changes
     * @return list<string>
     */
    public function details(?array $changes): array
    {
        $changes ??= [];
        $date = fn (string $value) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? implode('/', array_reverse(explode('-', $value))) : $value;

        return array_values(array_filter([
            ($changes['via'] ?? null) === 'counter' ? 'Émise au guichet, sans demande en ligne' : null,
            isset($changes['number']) ? 'Numéro : '.$changes['number'] : null,
            isset($changes['expires_at']) ? 'Échéance : '.$date((string) $changes['expires_at']) : null,
            array_key_exists('amount_xof', $changes) ? 'Montant : '.($changes['amount_xof'] ? Money::xof((int) $changes['amount_xof']) : 'sans paiement en ligne') : null,
            isset($changes['days']) ? 'Rappel à '.$changes['days'].' jours de l’échéance' : null,
            match ($changes['cause'] ?? null) {
                'agent' => 'Clos par un agent, avec un motif communiqué au chargeur',
                'suspended' => 'Clos par la suspension de la carte',
                default => null,
            },
        ]));
    }
}
