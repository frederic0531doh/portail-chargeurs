<?php

namespace App\Policies;

use App\Enums\ReviewStatus;
use App\Enums\StaffRole;
use App\Models\OrganizationDocument;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/** Pièce d'une structure : droits de la structure, et état de la pièce pour n'afficher que les boutons utiles. */
class OrganizationDocumentPolicy
{
    public function view(User $user, OrganizationDocument $document): Response
    {
        return Gate::forUser($user)->inspect('viewDocuments', $document->organization);
    }

    /** Retirer ou remplacer : pièce pas encore acceptée. */
    public function delete(User $user, OrganizationDocument $document): Response
    {
        $response = Gate::forUser($user)->inspect('manageDocuments', $document->organization);

        return $response->allowed() && $document->status === ReviewStatus::Accepted ? Response::deny() : $response;
    }

    /** Accepter ou refuser. Permission de RecordAction::transition() sur une pièce. */
    public function review(User $user, OrganizationDocument $document): bool
    {
        return $user->hasStaffRole(StaffRole::AccountOfficer) && $document->isReviewable();
    }
}
