<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Demande de terrain (parc, entrepôt, transit, escorte). */
enum FieldRequestStatus: string implements Status
{
    use IsStatus;

    case Draft = 'draft';
    case Submitted = 'submitted';
    case InReview = 'in_review';
    case Confirmed = 'confirmed';
    case Done = 'done';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Cancelled => 'draft',
            self::Submitted, self::Rejected => 'wait',
            self::InReview => 'info',
            self::Confirmed, self::Done => 'ok',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Draft => [self::Submitted, self::Cancelled],
            self::Submitted => [self::InReview, self::Cancelled],
            self::InReview => [self::Confirmed, self::Rejected],
            self::Confirmed => [self::Done, self::Cancelled],
            self::Done => [],
            self::Rejected => [],
            self::Cancelled => [],
        };
    }
}
