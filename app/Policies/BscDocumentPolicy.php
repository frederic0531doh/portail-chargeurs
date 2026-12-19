<?php

namespace App\Policies;

use App\Enums\BscStatus;
use App\Enums\ReviewStatus;
use App\Enums\StaffRole;
use App\Models\BscDocument;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/** Pièce d'un BSC : droits du dossier, et état du dossier pour n'afficher que les boutons utiles. */
class BscDocumentPolicy
{
    public function view(User $user, BscDocument $document): Response
    {
        return Gate::forUser($user)->inspect('view', $document->bscRequest);
    }

    /** Retirer : dossier modifiable, pièce pas encore acceptée. */
    public function delete(User $user, BscDocument $document): Response
    {
        $response = Gate::forUser($user)->inspect('update', $document->bscRequest);

        return $response->allowed() && (! $document->bscRequest->isEditable() || $document->status === ReviewStatus::Accepted)
            ? Response::deny()
            : $response;
    }

    /** Accepter ou refuser, pendant l'instruction. Permission de RecordAction::transition() sur une pièce. */
    public function review(User $user, BscDocument $document): bool
    {
        return $user->hasStaffRole(StaffRole::BscOfficer) && $document->bscRequest->status === BscStatus::InReview;
    }
}
