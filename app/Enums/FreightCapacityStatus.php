<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Camion disponible. `cancelled` : retiré par l'OIC (modération). */
enum FreightCapacityStatus: string implements Status
{
    use IsStatus;

    case Open = 'open';
    case Taken = 'taken';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function color(): string
    {
        return match ($this) {
            self::Open => 'ok',
            self::Taken => 'info',
            self::Expired, self::Cancelled => 'draft',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Open => [self::Taken, self::Expired, self::Cancelled],
            self::Taken => [],
            self::Expired => [],
            self::Cancelled => [],
        };
    }
}
