<?php

namespace App\Models;

use App\Enums\StaffRole as Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rôle attribué à un agent OIC (valeurs : App\Enums\StaffRole). */
#[Fillable(['role'])]
class StaffRole extends Model
{
    protected function casts(): array
    {
        return ['role' => Role::class];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
