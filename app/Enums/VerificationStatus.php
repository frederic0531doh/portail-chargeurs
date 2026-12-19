<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Compte chargeur (structure). */
enum VerificationStatus: string implements Status
{
    use IsStatus;

    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Suspended = 'suspended';

    public function color(): string
    {
        return match ($this) {
            self::Pending, self::Rejected, self::Suspended => 'wait',
            self::Verified => 'ok',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::Verified, self::Rejected],
            self::Verified => [self::Suspended, self::Pending], // Pending : information contrôlée modifiée
            self::Rejected => [self::Pending],
            self::Suspended => [self::Verified],
        };
    }
}
