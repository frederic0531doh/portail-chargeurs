<?php

namespace App\Support\Admin;

/**
 * Événements du journal (`activity_logs.action`) affichés sur la fiche d'un DUT. Les changements de statut viennent de
 * `status_histories`. La préparation du brouillon par le chargeur n'est pas montrée.
 */
enum DutEvent: string
{
    case Created = 'dut_document.created';
    case PdfGenerated = 'dut_document.pdf_generated';
    case PdfFailed = 'dut_document.pdf_failed';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'DUT créé',
            self::PdfGenerated => 'Document PDF préparé',
            self::PdfFailed => 'Préparation du PDF en échec',
        };
    }
}
