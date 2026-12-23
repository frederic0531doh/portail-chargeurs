<?php

namespace App\Models;

use App\Enums\TicketStatus;
use App\Models\Concerns\HasReference;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Ticket d’assistance ; `organization_id` et `user_id` nuls pour un invité. */
#[Fillable(['name', 'email', 'phone', 'service_id', 'subject', 'body'])]
class Ticket extends Model
{
    use HasFactory, HasReference, HasStatus, HasUuid, SoftDeletes;

    protected $attributes = ['status' => 'received'];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
            'attachment_size' => 'integer',
        ];
    }

    public function referencePrefix(): string
    {
        return 'TCK';
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Tous les messages, notes internes comprises : réservé aux agents.
     *
     * @return HasMany<TicketMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class);
    }

    /**
     * Messages visibles par le demandeur : **seule lecture admise** pour le chargeur, l'invité, l'API et les e-mails.
     *
     * @return HasMany<TicketMessage, $this>
     */
    public function visibleMessages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->where('is_internal', false);
    }

    /** Ouvert sans compte, depuis `/aide` : suivi par le lien signé reçu par e-mail. */
    public function isGuest(): bool
    {
        return $this->user_id === null && $this->organization_id === null;
    }

    public function hasAttachment(): bool
    {
        return $this->attachment_path !== null;
    }

    /** Tickets reçus ou en cours (file de l'assistance). */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [TicketStatus::Received, TicketStatus::InProgress]);
    }
}
