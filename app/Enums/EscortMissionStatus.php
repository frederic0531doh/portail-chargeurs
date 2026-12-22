<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Mission d’escorte. `cancelled` : demande annulée avant le départ. */
enum EscortMissionStatus: string implements Status
{
    use IsStatus;

    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function color(): string
    {
        return match ($this) {
            self::Planned => 'wait',
            self::InProgress => 'info',
            self::Done => 'ok',
            self::Cancelled => 'draft',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Planned => [self::InProgress, self::Cancelled],
            self::InProgress => [self::Done],
            self::Done, self::Cancelled => [],
        };
    }
}
