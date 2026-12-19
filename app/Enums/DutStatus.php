<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Document Unique des Transports. */
enum DutStatus: string implements Status
{
    use IsStatus;

    case Draft = 'draft';
    case Issued = 'issued';
    case InTransit = 'in_transit';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Cancelled => 'draft',
            self::Issued, self::Delivered => 'ok',
            self::InTransit => 'info',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Draft => [self::Issued, self::Cancelled],
            self::Issued => [self::InTransit, self::Cancelled],
            self::InTransit => [self::Delivered],
            self::Delivered => [],
            self::Cancelled => [],
        };
    }
}
