<?php

namespace App\Support\Admin;

use App\Enums\BscDocumentKind;
use App\Enums\BscFeeDecision;
use App\Support\Bsc\BscFields;
use App\Support\Money;

/**
 * Événements du journal (`activity_logs.action`) affichés sur la fiche d'un BSC. Les changements de statut n'y sont pas :
 * ils viennent de `status_histories`, avec leur motif.
 */
enum BscEvent: string
{
    case Created = 'bsc_request.created';
    case Updated = 'bsc_request.updated';
    case DocumentAdded = 'bsc_request.document_added';
    case DocumentRemoved = 'bsc_request.document_removed';
    case DocumentAccepted = 'bsc_document.accepted';
    case DocumentRejected = 'bsc_document.rejected';
    case Assigned = 'bsc_request.assigned';
    case FeeDecided = 'bsc_request.fee_decided';
    case FeeCorrected = 'bsc_request.fee_corrected';
    case PdfGenerated = 'bsc_request.pdf_generated';
    case PdfFailed = 'bsc_request.pdf_failed';
    case GuceSimulated = 'bsc_request.guce_simulated';
    case GuceSent = 'bsc_request.guce_sent';
    case GuceFailed = 'bsc_request.guce_failed';
    case GuceResent = 'bsc_request.guce_resent';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Demande créée',
            self::Updated => 'Informations modifiées',
            self::DocumentAdded => 'Pièce ajoutée',
            self::DocumentRemoved => 'Pièce retirée',
            self::DocumentAccepted => 'Pièce acceptée',
            self::DocumentRejected => 'Pièce refusée',
            self::Assigned => 'Dossier confié à un agent',
            self::FeeDecided => 'Frais décidés',
            self::FeeCorrected => 'Frais corrigés',
            self::PdfGenerated => 'Document PDF préparé',
            self::PdfFailed => 'Préparation du PDF en échec',
            self::GuceSimulated => 'Transmission au GUCE simulée, rien n’a été envoyé',
            self::GuceSent => 'Transmis au GUCE',
            self::GuceFailed => 'Transmission au GUCE en échec',
            self::GuceResent => 'Transmission au GUCE relancée',
        };
    }

    /** @param  array<int, mixed>  $fields  noms de colonnes ; un nom inconnu est tu */
    public static function fieldNames(array $fields): string
    {
        return implode(', ', array_map(fn (string $field) => __('validation.attributes.'.$field), array_intersect(BscFields::all(), $fields)));
    }

    /**
     * Détails lisibles de `changes`. Seules les valeurs attendues sont rendues : toute autre donnée du journal est tue.
     *
     * @param  array<string, mixed>|null  $changes
     * @param  array<string, string>  $agents  uuid => nom
     * @param  BscDocumentKind|null  $kind  type de la pièce, pour une décision sur une pièce
     * @return list<string>
     */
    public function details(?array $changes, array $agents = [], ?BscDocumentKind $kind = null): array
    {
        $text = fn (string $key) => is_string($changes[$key] ?? null) ? $changes[$key] : '';
        $amount = fn (string $key) => is_int($changes[$key] ?? null) ? Money::xof($changes[$key]) : '';
        $decision = BscFeeDecision::tryFrom($text('fee_decision'));
        $fees = $decision === BscFeeDecision::Charged ? $amount('amount_xof') : ($decision?->label() ?? '');

        $lines = match ($this) {
            self::Created => ['Refaite à partir de' => $text('copied_from')],
            self::Updated => ['Champs modifiés' => self::fieldNames((array) ($changes['fields'] ?? []))],
            self::DocumentAdded, self::DocumentRemoved => ['Pièce' => BscDocumentKind::tryFrom($text('kind'))?->label() ?? ''],
            self::DocumentAccepted, self::DocumentRejected => ['Pièce' => $kind?->label() ?? ''],
            self::Assigned => ['Agent' => $agents[$text('agent')] ?? 'compte supprimé'],
            self::FeeDecided => ['Frais' => $fees],
            self::FeeCorrected => ['Ancien montant' => $amount('previous_amount_xof'), 'Nouveaux frais' => $fees, 'Motif interne' => $text('reason')],
            default => [],
        };
        $lines = array_filter($lines, fn (string $line) => $line !== '');

        return array_map(fn (string $label, string $line) => "{$label} : {$line}", array_keys($lines), $lines);
    }
}
