<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Bordereau de Suivi de Cargaison. `in_review → validated` : seulement si aucun frais n’est exigé. */
enum BscStatus: string implements Status
{
    use IsStatus;

    case Draft = 'draft';
    case Submitted = 'submitted';
    case InReview = 'in_review';
    case Incomplete = 'incomplete';
    case AwaitingPayment = 'awaiting_payment';
    case Validated = 'validated';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Cancelled => 'draft',
            self::Submitted, self::InReview => 'info',
            self::Incomplete, self::AwaitingPayment, self::Rejected => 'wait',
            self::Validated => 'ok',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Draft => [self::Submitted, self::Cancelled],
            self::Submitted => [self::InReview],
            self::InReview => [self::Incomplete, self::AwaitingPayment, self::Validated, self::Rejected],
            self::Incomplete => [self::Submitted, self::Cancelled],
            self::AwaitingPayment => [self::Validated],
            self::Validated => [],
            self::Rejected => [],
            self::Cancelled => [],
        };
    }
}
