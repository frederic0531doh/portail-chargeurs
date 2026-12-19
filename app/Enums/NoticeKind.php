<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum NoticeKind: string
{
    use HasLabel;

    case Info = 'info';
    case Maintenance = 'maintenance';
    case Training = 'training';
    case Alert = 'alert';

    /** Pastille du portail : `ok`, `wait`, `info` ou `draft`. */
    public function color(): string
    {
        return match ($this) {
            self::Info => 'info',
            self::Maintenance, self::Alert => 'wait',
            self::Training => 'ok',
        };
    }
}
