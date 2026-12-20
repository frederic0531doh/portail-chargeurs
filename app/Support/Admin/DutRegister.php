<?php

namespace App\Support\Admin;

use App\Enums\DutStatus;
use App\Models\DutDocument;
use App\Support\DisplayDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** DUT consultés par l'OIC. Le chargeur les émet lui-même : il n'y a ni file d'attente, ni décision en attente. */
final class DutRegister
{
    /**
     * DUT émis. Un brouillon n'est jamais montré, même annulé ensuite par le chargeur.
     *
     * @return Builder<DutDocument>
     */
    public static function issued(): Builder
    {
        return DutDocument::query()->whereNot('dut_documents.status', DutStatus::Draft)
            ->where(fn (Builder $query) => $query->whereNot('dut_documents.status', DutStatus::Cancelled)
                ->orWhereNotNull('dut_documents.issued_at')
                // Écrit seulement à l'émission : les DUT d'avant la colonne `issued_at` n'ont que lui.
                ->orWhereNotNull('dut_documents.qr_token'));
    }

    /**
     * Recherche du domaine (référence, immatriculation, transporteur, trajet…), et structure.
     *
     * @param  Builder<DutDocument>  $query
     * @return Builder<DutDocument>
     */
    public static function search(Builder $query, string $term): Builder
    {
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        return $query->where(fn (Builder $query) => $query
            ->whereHas('organization', fn (Builder $query) => $query->whereRaw("organizations.legal_name like ? escape '!'", [$like]))
            // La recherche du domaine retire ces caractères : un terme vide y correspondrait à tout.
            ->when(trim($term, ' \\%_') !== '', fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query->search($term))));
    }

    /**
     * Émis entre ces deux jours compris, à l'heure de l'OIC.
     *
     * @param  Builder<DutDocument>  $query
     * @param  string  $from  AAAA-MM-JJ ; une date vide ou illisible ne filtre pas
     * @return Builder<DutDocument>
     */
    public static function issuedBetween(Builder $query, string $from, string $to): Builder
    {
        return $query
            ->when(self::day($from), fn (Builder $query, CarbonImmutable $day) => $query->where('dut_documents.issued_at', '>=', $day->utc()))
            ->when(self::day($to), fn (Builder $query, CarbonImmutable $day) => $query->where('dut_documents.issued_at', '<', $day->addDay()->utc()));
    }

    /** Départ prévu. Minuit : saisi sans heure, comme sur le PDF. */
    public static function departure(DutDocument $dut): ?string
    {
        return DisplayDate::format($dut->departure_at, DisplayDate::format($dut->departure_at, 'HH:mm') === '00:00' ? 'DD/MM/YYYY' : 'DD/MM/YYYY HH:mm');
    }

    private static function day(string $value): ?CarbonImmutable
    {
        return preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/', $value, $date) && checkdate((int) $date[2], (int) $date[3], (int) $date[1])
            ? CarbonImmutable::parse($value, config('portail.timezone'))
            : null;
    }
}
