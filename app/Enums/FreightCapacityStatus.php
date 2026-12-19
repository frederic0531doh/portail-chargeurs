<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Camion disponible. */
enum FreightCapacityStatus: string implements Status
{
    use IsStatus;

    case Open = 'open';
    case Taken = 'taken';
    case Expired = 'expired';

    public function color(): string
    {
        return match ($this) {
            self::Open => 'ok',
            self::Taken => 'info',
            self::Expired => 'draft',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Open => [self::Taken, self::Expired],
            self::Taken => [],
            self::Expired => [],
        };
    }
}
