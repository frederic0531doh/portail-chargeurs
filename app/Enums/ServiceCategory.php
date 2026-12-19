<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum ServiceCategory: string
{
    use HasLabel;

    case Online = 'online';
    case Field = 'field';
    case Support = 'support';
}
