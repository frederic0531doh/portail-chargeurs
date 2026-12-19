<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum DocumentKind: string
{
    use HasLabel;

    case Procedure = 'procedure';
    case Guide = 'guide';
    case Form = 'form';
    case Regulation = 'regulation';
}
