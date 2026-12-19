<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Paiement. */
enum PaymentStatus: string implements Status
{
    use IsStatus;

    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Refunded = 'refunded';

    public function color(): string
    {
        return match ($this) {
            self::Pending, self::Failed => 'wait',
            self::Paid => 'ok',
            self::Refunded => 'info',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::Paid, self::Failed],
            self::Paid => [self::Refunded],
            self::Failed => [],
            self::Refunded => [],
        };
    }
}
