<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Ticket d’assistance. */
enum TicketStatus: string implements Status
{
    use IsStatus;

    case Received = 'received';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function color(): string
    {
        return match ($this) {
            self::Received => 'wait',
            self::InProgress => 'info',
            self::Resolved => 'ok',
            self::Closed => 'draft',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Received => [self::InProgress],
            self::InProgress => [self::Resolved],
            self::Resolved => [self::Closed],
            self::Closed => [],
        };
    }
}
