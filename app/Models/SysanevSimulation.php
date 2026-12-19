<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cache facultatif des simulations SYSANEV (intégration à confirmer). */
#[Fillable(['external_id', 'title', 'total_cost_xof', 'created_at_remote', 'url'])]
class SysanevSimulation extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'created_at_remote' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
