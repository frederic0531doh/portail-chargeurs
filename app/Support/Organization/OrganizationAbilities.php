<?php

namespace App\Support\Organization;

use App\Enums\OrganizationRole;
use App\Enums\VerificationStatus;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Boutons proposés au chargeur : droit donné par la policy et statut de la structure. Bloc `actions` de l'API, et
 * écrans du portail. Chaque action refait ces contrôles.
 */
final class OrganizationAbilities
{
    /** @return array{can_edit_contact: bool, can_change_identity: bool, can_resubmit: bool, can_view_documents: bool, can_add_document: bool, can_manage_members: bool, can_leave: bool} */
    public static function for(User $user, Organization $organization): array
    {
        $gate = Gate::forUser($user);
        $status = $organization->verification_status;

        return [
            'can_edit_contact' => $gate->allows('updateContact', $organization),
            'can_change_identity' => $status === VerificationStatus::Verified && $gate->allows('changeIdentity', $organization),
            'can_resubmit' => $status === VerificationStatus::Rejected && $gate->allows('resubmit', $organization),
            'can_view_documents' => $gate->allows('viewDocuments', $organization),
            'can_add_document' => $gate->allows('manageDocuments', $organization),
            'can_manage_members' => $gate->allows('manageMembers', $organization),
            'can_leave' => $gate->allows('leave', $organization)
                && ($user->organizationRole($organization) !== OrganizationRole::Owner || $organization->hasOtherActiveOwner($user)),
        ];
    }
}
