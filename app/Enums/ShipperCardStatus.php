<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/**
 * Carte du chargeur. `active`, `expiring` ou `expired → active` : renouvellement ; `suspended → active`, `expiring` ou
 * `expired` : réactivation, selon l'échéance. `pending → refused` : demande refusée ; `refused → pending` : nouvelle
 * demande, `refused → active` : émission au guichet.
 */
enum ShipperCardStatus: string implements Status
{
    use IsStatus;

    case Pending = 'pending';
    case Active = 'active';
    case Expiring = 'expiring';
    case Expired = 'expired';
    case Suspended = 'suspended';
    case Refused = 'refused';

    public function color(): string
    {
        return match ($this) {
            self::Pending, self::Expiring, self::Suspended => 'wait',
            self::Active => 'ok',
            self::Expired, self::Refused => 'draft',
        };
    }

    /** Carte en cours de validité : PDF fourni, vérification « valable » si l'échéance n'est pas passée. */
    public function isCurrent(): bool
    {
        return in_array($this, [self::Active, self::Expiring], true);
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::Active, self::Refused],
            self::Active => [self::Active, self::Expiring, self::Suspended],
            self::Expiring => [self::Active, self::Expired, self::Suspended],
            self::Expired => [self::Active],
            self::Suspended => [self::Active, self::Expiring, self::Expired],
            self::Refused => [self::Pending, self::Active],
        };
    }
}
