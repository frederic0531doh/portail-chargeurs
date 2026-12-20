<?php

namespace App\Actions\Organization\Concerns;

use App\Enums\ReviewStatus;
use App\Models\Organization;
use App\Models\OrganizationDocument;
use App\Models\StatusHistory;
use App\Models\User;

/**
 * accepted → pending, quand une information contrôlée change : la pièce a été acceptée pour les anciennes informations.
 * Volontairement absent de ReviewStatus::transitions() : aucun agent ne peut choisir ce retour.
 */
trait ReopensDocuments
{
    /** À appeler dans la transaction, la structure étant verrouillée. `reviewed_at` et `reviewed_by` gardent l'ancien contrôle. */
    private function reopenDocuments(Organization $organization, User $shipper): void
    {
        $organization->documents()->where('status', ReviewStatus::Accepted)->get()->each(function (OrganizationDocument $document) use ($shipper) {
            $change = ['from' => ReviewStatus::Accepted->value, 'to' => ReviewStatus::Pending->value];

            $document->forceFill(['status' => ReviewStatus::Pending])->save();
            $document->statusHistories()->save(new StatusHistory([...$change, 'user_id' => $shipper->getKey()]));
            $document->logActivity($document->getMorphClass().'.pending', $change, $shipper);
        });

        $organization->unsetRelation('documents');
    }
}
