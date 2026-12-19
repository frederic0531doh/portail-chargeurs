<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** État d'une invitation, déduit de ses dates : aucune colonne ne le conserve. */
enum OrganizationInvitationStatus: string
{
    use HasLabel;

    case Pending = 'pending';
    case Expired = 'expired';
    case Accepted = 'accepted';
    case Cancelled = 'cancelled';

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'info',
            self::Expired => 'wait',
            self::Accepted => 'ok',
            self::Cancelled => 'draft',
        };
    }
}
