<?php

namespace App\Support\Payment;

use App\Models\Payment;
use App\Support\DisplayDate;
use App\Support\PayableTypes;
use Generator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export comptable des paiements d'une période, écrit en flux avec `fputcsv` (sans paquet) : UTF-8 avec BOM, séparateur
 * `;` pour Excel ; une cellule qui commence par `=`, `+`, `-` ou `@` est préfixée d'une apostrophe. `rows()` reste la
 * source des lignes si l'export passe un jour à `spatie/simple-excel`. Format comptable attendu : [à fournir] par l'OIC.
 */
final class AccountingExport
{
    public const DELIMITER = ';';

    /** @param  array<string, string|null>  $filters  filtres validés par PaymentSearch::rules(true) */
    public function __construct(private readonly array $filters) {}

    /** @return list<string> */
    public static function header(): array
    {
        return ['Identifiant', 'Dossier', 'Type', 'Structure', 'NCC', 'Montant (FCFA)', 'Statut', 'Prestataire', 'Référence prestataire', 'Créé le', 'Payé le', 'Remboursé le', 'Référence du virement'];
    }

    public function count(): int
    {
        return PaymentSearch::query($this->filters)->toBase()->getCountForPagination();
    }

    /**
     * Lignes de données, par ordre de création, lues par lots.
     *
     * @return Generator<int, list<string>>
     */
    public function rows(): Generator
    {
        $query = PaymentSearch::query($this->filters)->reorder();

        foreach ($query->lazyById(500) as $payment) {
            /** @var Payment $payment */
            yield [
                $payment->uuid,
                (string) $payment->payable?->reference,
                PayableTypes::nameOf($payment->payable_type),
                (string) $payment->organization?->legal_name,
                (string) $payment->organization?->ncc,
                (string) $payment->amount_xof,
                $payment->status->label(),
                (string) $payment->provider,
                (string) $payment->provider_reference,
                (string) DisplayDate::format($payment->created_at, 'DD/MM/YYYY HH:mm'),
                (string) DisplayDate::format($payment->paid_at, 'DD/MM/YYYY HH:mm'),
                (string) DisplayDate::format($payment->refunded_at, 'DD/MM/YYYY HH:mm'),
                (string) $payment->refund_reference,
            ];
        }
    }

    /** @param  resource  $handle  flux ouvert en écriture */
    public function writeTo($handle): void
    {
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, self::header(), self::DELIMITER, '"', '');

        foreach ($this->rows() as $row) {
            fputcsv($handle, array_map(self::neutralize(...), $row), self::DELIMITER, '"', '');
        }
    }

    public function fileName(): string
    {
        return 'paiements-'.str_replace('-', '', (string) $this->filters['from']).'-'.str_replace('-', '', (string) $this->filters['to']).'.csv';
    }

    public function download(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            $this->writeTo($handle);
            fclose($handle);
        }, $this->fileName(), [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Une cellule n'est jamais lue comme une formule par un tableur. */
    public static function neutralize(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
