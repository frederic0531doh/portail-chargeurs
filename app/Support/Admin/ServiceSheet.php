<?php

namespace App\Support\Admin;

use App\Enums\BscDocumentKind;
use App\Models\Service;
use App\Models\ServiceRequirement;

/** Lecture d'une fiche service dans l'administration : textes attendus de l'OIC, traductions, tailles de fichier. */
final class ServiceSheet
{
    /** @var array<string, string> champ traduit (sans suffixe) => libellé */
    public const TEXTS = [
        'title' => 'Titre',
        'summary' => 'Résumé',
        'body' => 'À quoi ça sert',
        'audience' => 'Public concerné',
        'access_note' => 'Accès',
    ];

    /** Vrai pour un texte vide ou porteur d'un passage entre crochets, encore attendu de l'OIC. */
    public static function isPending(?string $text): bool
    {
        return blank($text) || preg_match('/\[[^\]]*\]/u', $text) === 1;
    }

    /**
     * Rubriques à compléter dans une langue : textes de la fiche, frais et délais (en français seulement : colonnes
     * sans traduction), étapes et pièces.
     *
     * @return list<string>
     */
    public static function pending(Service $service, string $locale = 'fr'): array
    {
        $pending = collect(self::TEXTS)
            ->filter(fn (string $label, string $field) => self::isPending($service->getAttribute($field.'_'.$locale)))
            ->values();

        if ($locale === 'fr') {
            $pending->push(...collect(['fee_note' => 'Frais', 'delay_note' => 'Délai'])
                ->filter(fn (string $label, string $field) => self::isPending($service->getAttribute($field)))
                ->values());
        }

        if ($service->steps->isEmpty() || $service->steps->contains(fn ($step) => self::isPending($step->getAttribute('title_'.$locale)))) {
            $pending->push('Étapes');
        }

        if ($service->requirements->isEmpty() || $service->requirements->contains(fn ($requirement) => self::isPending($requirement->getAttribute('label_'.$locale)))) {
            $pending->push('Pièces à fournir');
        }

        return $pending->all();
    }

    /** Type de pièce contrôlé à la soumission, en clair (BscDocumentKind pour la fiche `bsc`). */
    public static function documentKindLabel(ServiceRequirement $requirement): ?string
    {
        if ($requirement->document_kind === null) {
            return null;
        }

        return BscDocumentKind::tryFrom($requirement->document_kind)?->label() ?? $requirement->document_kind;
    }

    /** Taille d'un fichier : « 850 o », « 12,4 Ko », « 1,2 Mo ». */
    public static function size(?int $bytes): ?string
    {
        if ($bytes === null) {
            return null;
        }

        foreach (['Go' => 1024 ** 3, 'Mo' => 1024 ** 2, 'Ko' => 1024] as $unit => $factor) {
            if ($bytes >= $factor) {
                return number_format($bytes / $factor, 1, ',', "\u{202F}").' '.$unit;
            }
        }

        return $bytes.' o';
    }
}
