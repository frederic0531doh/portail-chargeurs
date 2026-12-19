<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Inscription à un séminaire. */
enum SeminarRegistrationStatus: string implements Status
{
    use IsStatus;

    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Attended = 'attended';
    case Cancelled = 'cancelled';

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'wait',
            self::Confirmed, self::Attended => 'ok',
            self::Cancelled => 'draft',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Attended, self::Cancelled],
            self::Attended => [],
            self::Cancelled => [],
        };
    }
}
