<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Message d'un ticket. `is_internal` : note réservée aux agents, jamais montrée au demandeur (Ticket::visibleMessages()).
 * `from_requester` : message du demandeur, chargeur ou invité (`user_id` nul pour un invité).
 */
#[Fillable(['body'])]
class TicketMessage extends Model
{
    use HasFactory, HasUuid;

    protected function casts(): array
    {
        return [
            'is_internal' => 'boolean',
            'from_requester' => 'boolean',
            'attachment_size' => 'integer',
        ];
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasAttachment(): bool
    {
        return $this->attachment_path !== null;
    }
}
