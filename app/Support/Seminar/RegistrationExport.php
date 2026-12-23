<?php

namespace App\Support\Seminar;

use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use App\Support\DisplayDate;
use Generator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Inscriptions d'une session en CSV, écrites en flux avec `fputcsv` (sans paquet) : UTF-8 avec BOM et séparateur `;`
 * pour Excel. Une cellule qui commence par `=`, `+`, `-` ou `@` est préfixée d'une apostrophe (injection de formule).
 * `rows()` reste la source des lignes si l'export passe un jour à `spatie/simple-excel`.
 */
final class RegistrationExport
{
    public const DELIMITER = ';';

    public function __construct(private readonly SeminarSession $session) {}

    /** @return list<string> */
    public static function header(): array
    {
        return ['Référence', 'Structure', 'Participant', 'E-mail', 'Téléphone', 'Statut', 'Montant (FCFA)', 'Inscrit le', 'Confirmée le', 'Présent le', 'Annulée le'];
    }

    public function count(): int
    {
        return $this->session->registrations()->count();
    }

    /**
     * Lignes de données, dans l'ordre d'inscription, lues par lots.
     *
     * @return Generator<int, list<string>>
     */
    public function rows(): Generator
    {
        $query = $this->session->registrations()->with('organization:id,legal_name')->orderBy('id');

        foreach ($query->lazyById(500) as $registration) {
            /** @var SeminarRegistration $registration */
            yield [
                (string) $registration->reference,
                (string) $registration->organization?->legal_name,
                $registration->participant_name,
                $registration->participant_email,
                (string) $registration->participant_phone,
                $registration->status->label(),
                $registration->amount_xof === null ? '' : (string) $registration->amount_xof,
                (string) DisplayDate::format($registration->created_at, 'DD/MM/YYYY HH:mm'),
                (string) DisplayDate::format($registration->confirmed_at, 'DD/MM/YYYY HH:mm'),
                (string) DisplayDate::format($registration->attended_at, 'DD/MM/YYYY HH:mm'),
                (string) DisplayDate::format($registration->cancelled_at, 'DD/MM/YYYY HH:mm'),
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
        return 'inscriptions-'.(Str::slug((string) $this->session->title_fr) ?: 'session').'-'.now(config('portail.timezone'))->format('Ymd-Hi').'.csv';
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
