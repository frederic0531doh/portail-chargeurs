<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Proposition d’un transporteur. */
enum FreightProposalStatus: string implements Status
{
    use IsStatus;

    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function color(): string
    {
        return match ($this) {
            self::Pending, self::Rejected => 'wait',
            self::Accepted => 'ok',
            self::Withdrawn => 'draft',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::Accepted, self::Rejected, self::Withdrawn],
            self::Accepted => [],
            self::Rejected => [],
            self::Withdrawn => [],
        };
    }
}
