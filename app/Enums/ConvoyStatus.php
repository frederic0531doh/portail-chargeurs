<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Convoi. */
enum ConvoyStatus: string implements Status
{
    use IsStatus;

    case Planned = 'planned';
    case EnRoute = 'en_route';
    case Stopped = 'stopped';
    case Arrived = 'arrived';
    case Cancelled = 'cancelled';

    public function color(): string
    {
        return match ($this) {
            self::Planned, self::Cancelled => 'draft',
            self::EnRoute => 'info',
            self::Stopped => 'wait',
            self::Arrived => 'ok',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Planned => [self::EnRoute, self::Cancelled],
            self::EnRoute => [self::Stopped, self::Arrived],
            self::Stopped => [self::EnRoute, self::Arrived],
            self::Arrived => [],
            self::Cancelled => [],
        };
    }
}
