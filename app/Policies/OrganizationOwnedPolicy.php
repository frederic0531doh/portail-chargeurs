<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Consultation d'un dossier rattaché à une structure (`organization_id`) : ses membres et les agents
 * du module. Tout autre compte reçoit 404. Les droits d'action s'ajoutent avec chaque module.
 */
abstract class OrganizationOwnedPolicy
{
    /** @return list<StaffRole> */
    abstract protected function staffRoles(): array;

    public function view(User $user, Model $record): Response
    {
        $allowed = $user->isShipper()
            ? $user->organizations->contains('id', $record->organization_id)
            : $user->hasStaffRole(...$this->staffRoles());

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }
}
