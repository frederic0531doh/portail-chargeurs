<?php

namespace App\Models;

use App\Enums\BroadcastChannel;
use App\Enums\NoticePushTarget;
use App\Enums\ShipperProfile;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Envoi ciblé de l'OIC (`/admin/notifications`) : message libre, canaux, cible et nombre de destinataires. Aucune
 * adresse n'est conservée. Écrit par App\Actions\Notice\SendNotificationBroadcast seulement.
 */
class NotificationBroadcast extends Model
{
    use HasFactory, HasTranslations, HasUuid, LogsActivity;

    protected function casts(): array
    {
        return [
            'channels' => AsEnumCollection::of(BroadcastChannel::class),
            'target' => NoticePushTarget::class,
            'target_profile' => ShipperProfile::class,
            'recipients' => 'integer',
            'devices' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function sendsPush(): bool
    {
        return $this->channels->contains(BroadcastChannel::Push);
    }

    public function sendsMail(): bool
    {
        return $this->channels->contains(BroadcastChannel::Mail);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** @return BelongsTo<Organization, $this> */
    public function targetOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'target_organization_id');
    }
}
