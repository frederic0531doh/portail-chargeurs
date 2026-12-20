<?php

namespace App\Support\Organization;

use App\Enums\OrganizationDocumentKind;
use App\Enums\ReviewStatus;
use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\OrganizationDocument;
use Illuminate\Support\Collection;

/**
 * Ce qui empêche de vérifier une structure à cause de ses pièces. VerifyOrganization lève ce refus ; l'administration
 * en affiche le message (`getMessage()`) avant le clic. Aucune pièce : aucun blocage.
 */
final class VerificationBlocker
{
    public static function for(Organization $organization): ?ActionRefused
    {
        $documents = $organization->loadMissing('documents')->documents;
        $pending = $documents->filter(fn (OrganizationDocument $document) => $document->status === ReviewStatus::Pending);
        $refused = $documents->filter(fn (OrganizationDocument $document) => $document->status === ReviewStatus::Rejected && ! self::isReplaced($document, $documents));

        return match (true) {
            $pending->isNotEmpty() => ActionRefused::because('organization.documents_not_reviewed', ['documents' => self::names($pending)]),
            $refused->isNotEmpty() => ActionRefused::because('organization.documents_rejected', ['documents' => self::names($refused)]),
            default => null,
        };
    }

    /**
     * Une pièce du même type ajoutée après le refus tient lieu de remplacement. Deux « autres » pièces peuvent n'avoir
     * aucun rapport : celles-là se remplacent ou se retirent explicitement.
     *
     * @param  Collection<int, OrganizationDocument>  $documents
     */
    private static function isReplaced(OrganizationDocument $refused, Collection $documents): bool
    {
        return $refused->kind !== OrganizationDocumentKind::Other && $refused->reviewed_at !== null
            && $documents->contains(fn (OrganizationDocument $document) => $document->kind === $refused->kind
                && $document->getKey() > $refused->getKey() && $document->created_at >= $refused->reviewed_at);
    }

    /** @param  Collection<int, OrganizationDocument>  $documents */
    private static function names(Collection $documents): string
    {
        return $documents->map(fn (OrganizationDocument $document) => $document->kind->label())->unique()->implode(', ');
    }
}
