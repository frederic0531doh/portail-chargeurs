<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** Décision de frais prise par l'agent à la validation d'un BSC. En base, `null` = pas encore décidé. */
enum BscFeeDecision: string
{
    use HasLabel;

    case Charged = 'charged';
    case Waived = 'waived';
}
