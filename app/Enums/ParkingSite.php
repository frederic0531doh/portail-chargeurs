<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum ParkingSite: string
{
    use HasLabel;

    case AbidjanPort = 'abidjan_port';
    case SanPedroPort = 'san_pedro_port';
}
