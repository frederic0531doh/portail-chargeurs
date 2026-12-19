<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** Transmission d'un BSC validé au GUCE. `simulated` : connecteur factice, rien n'a été envoyé. */
enum GuceStatus: string
{
    use HasLabel;

    case Pending = 'pending';
    case Simulated = 'simulated';
    case Sent = 'sent';
    case Failed = 'failed';

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'info',
            self::Simulated => 'draft',
            self::Sent => 'ok',
            self::Failed => 'wait',
        };
    }
}
