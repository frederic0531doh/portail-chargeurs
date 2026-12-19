<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Carte du chargeur. `active → active` : renouvellement. */
enum ShipperCardStatus: string implements Status
{
    use IsStatus;

    case Pending = 'pending';
    case Active = 'active';
    case Expiring = 'expiring';
    case Expired = 'expired';
    case Suspended = 'suspended';

    public function color(): string
    {
        return match ($this) {
            self::Pending, self::Expiring, self::Suspended => 'wait',
            self::Active => 'ok',
            self::Expired => 'draft',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::Active],
            self::Active => [self::Active, self::Expiring, self::Suspended],
            self::Expiring => [self::Active, self::Expired],
            self::Expired => [],
            self::Suspended => [],
        };
    }
}
