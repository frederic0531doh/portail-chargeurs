<?php

namespace App\Enums;

use App\Enums\Concerns\IsStatus;
use App\Enums\Contracts\Status;

/** Contrôle d’une pièce jointe (structure ou BSC). */
enum ReviewStatus: string implements Status
{
    use IsStatus;

    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function color(): string
    {
        return match ($this) {
            self::Pending, self::Rejected => 'wait',
            self::Accepted => 'ok',
        };
    }

    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::Accepted, self::Rejected],
            // Correction d'une erreur, avant la décision sur le dossier.
            self::Accepted => [self::Rejected],
            self::Rejected => [self::Accepted],
        };
    }
}
