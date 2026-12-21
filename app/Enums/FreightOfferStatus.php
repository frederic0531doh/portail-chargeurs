<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Offre de fret. */
enum FreightOfferStatus: string implements Status
{
    use IsStatus;

    case Draft = 'draft';
    case Open = 'open';
    case Awarded = 'awarded';
    case Closed = 'closed';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Closed, self::Expired, self::Cancelled => 'draft',
            self::Open => 'info',
            self::Awarded => 'ok',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Draft => [self::Open, self::Cancelled],
            self::Open => [self::Awarded, self::Expired, self::Cancelled],
            self::Awarded => [self::Closed],
            self::Closed => [],
            self::Expired => [],
            self::Cancelled => [],
        };
    }
}
