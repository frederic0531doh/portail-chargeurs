<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Paiement. `cancelled` : le montant dû a changé avant la confirmation (décision de l'OIC) ; `failed` : échec chez le prestataire. */
enum PaymentStatus: string implements Status
{
    use IsStatus;

    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    public function color(): string
    {
        return match ($this) {
            self::Pending, self::Failed => 'wait',
            self::Paid => 'ok',
            self::Refunded => 'info',
            self::Cancelled => 'draft',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::Paid, self::Failed, self::Cancelled],
            self::Paid => [self::Refunded],
            self::Failed => [],
            self::Cancelled => [],
            self::Refunded => [],
        };
    }
}
