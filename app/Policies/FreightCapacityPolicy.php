<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\FreightCapacity;
use App\Models\User;
use App\Policies\Concerns\ChecksFreightMembership;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Camions disponibles : lus par leur structure, par les agents de la Bourse de Fret et par tout chargeur tant qu'ils sont
 * sur la place de marché. Publier : `offerTransport` sur la structure (OrganizationPolicy).
 */
class FreightCapacityPolicy extends OrganizationOwnedPolicy
{
    use ChecksFreightMembership;

    protected function staffRoles(): array
    {
        return [StaffRole::FreightManager];
    }

    /** @param  FreightCapacity  $record */
    public function view(User $user, Model $record): Response
    {
        if (! $user->isShipper() || $this->isMember($user, $record->organization_id)) {
            return parent::view($user, $record);
        }

        $visible = $this->hasOrganization($user) && FreightCapacity::query()->available()->whereKey($record->getKey())->exists();

        return $visible ? Response::allow() : Response::denyAsNotFound();
    }

    /** Liste des agents. */
    public function viewAny(User $user): bool
    {
        return $user->hasStaffRole(...$this->staffRoles());
    }

    /** « Plus disponible » : titulaire ou gestionnaire, sauf structure suspendue. */
    public function close(User $user, FreightCapacity $capacity): Response
    {
        return $this->manager($user, $capacity->organization);
    }

    /** Retirer de la place de marché, avec un motif. */
    public function moderate(User $user, FreightCapacity $capacity): bool
    {
        return $user->hasStaffRole(...$this->staffRoles());
    }
}
