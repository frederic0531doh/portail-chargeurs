<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** Appartenance d'un utilisateur à une structure. */
class OrganizationUser extends Pivot
{
    protected $table = 'organization_user';

    public $incrementing = true;

    protected function casts(): array
    {
        return [
            'role' => OrganizationRole::class,
            'invited_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }
}
