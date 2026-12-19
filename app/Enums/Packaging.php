<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum Packaging: string
{
    use HasLabel;

    case Container20 = 'container_20';
    case Container40 = 'container_40';
    case Bulk = 'bulk';
    case Breakbulk = 'breakbulk';
}
