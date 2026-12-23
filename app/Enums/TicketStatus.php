<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Ticket d’assistance (docs/portail/workflows.md, « Tickets »). `closed` est définitif. */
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

    public function isOpen(): bool
    {
        return $this !== self::Closed;
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Received => [self::InProgress, self::Resolved, self::Closed],
            self::InProgress => [self::Resolved, self::Closed],
            self::Resolved => [self::InProgress, self::Closed], // réponse du demandeur : ticket rouvert
            self::Closed => [],
        };
    }
}
