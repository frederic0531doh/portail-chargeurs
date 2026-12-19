<?php

namespace App\Models;

use App\Enums\EscortMissionStatus;
use App\Models\Concerns\HasStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['team_label', 'departure_at', 'route', 'report'])]
class EscortMission extends Model
{
    use HasFactory, HasStatus;

    protected $attributes = ['status' => 'planned'];

    protected function casts(): array
    {
        return [
            'status' => EscortMissionStatus::class,
            'departure_at' => 'datetime',
            'route' => 'array',
        ];
    }

    /** @return BelongsTo<FieldRequest, $this> */
    public function fieldRequest(): BelongsTo
    {
        return $this->belongsTo(FieldRequest::class);
    }
}
