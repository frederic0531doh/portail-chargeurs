<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Mission d’escorte. */
enum EscortMissionStatus: string implements Status
{
    use IsStatus;

    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Done = 'done';

    public function color(): string
    {
        return match ($this) {
            self::Planned => 'wait',
            self::InProgress => 'info',
            self::Done => 'ok',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Planned => [self::InProgress],
            self::InProgress => [self::Done],
            self::Done => [],
        };
    }
}
