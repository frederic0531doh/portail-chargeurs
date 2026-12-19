<?php

namespace App\Actions\Organization\Concerns;

use App\Models\Organization;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Chaque action relit la structure sous verrou, dans sa transaction : de deux décisions simultanées, une seule passe. */
trait LocksOrganization
{
    private function lock(Organization $organization): Organization
    {
        $fresh = Organization::query()->lockForUpdate()->findOrFail($organization->getKey());
        $organization->setRawAttributes($fresh->getAttributes(), true);

        return $organization->unsetRelation('documents')->unsetRelation('members')->unsetRelation('invitations');
    }

    /** Verrouille, puis revérifie le droit avec le rôle actuel : il a pu être retiré pendant l'attente du verrou. */
    private function lockAs(User $user, string $ability, Organization $organization): Organization
    {
        $this->lock($organization);
        Gate::forUser($user->unsetRelation('organizations'))->authorize($ability, $organization);

        return $organization;
    }

    /**
     * NCC pris par une autre structure depuis la validation.
     *
     * @template T
     *
     * @param  Closure(): T  $save
     * @return T
     */
    private function withUniqueNcc(Closure $save): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'ncc' => __('validation.unique', ['attribute' => __('validation.attributes.ncc')]),
            ]);
        }
    }
}
