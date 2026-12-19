<?php

namespace App\Actions\Organization;

use App\Actions\Organization\Concerns\LocksOrganization;
use App\Enums\ReviewStatus;
use App\Exceptions\ActionRefused;
use App\Models\OrganizationDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Retire une pièce que l'OIC n'a pas acceptée. Suppression logique : le fichier est conservé (domaine.md, règle 9). */
class RemoveOrganizationDocument
{
    use LocksOrganization;

    public function handle(OrganizationDocument $document, User $user): void
    {
        $organization = $document->organization;
        Gate::forUser($user)->authorize('manageDocuments', $organization);

        DB::transaction(function () use ($document, $organization, $user) {
            $this->lockAs($user, 'manageDocuments', $organization);
            $document = $organization->documents()->findOrFail($document->getKey());

            if ($document->status === ReviewStatus::Accepted) {
                throw ActionRefused::because('organization.document_locked');
            }

            $document->delete();
            $organization->logActivity('organization.document_removed', ['kind' => $document->kind->value], $user);
        });
    }
}
