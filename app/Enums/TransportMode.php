<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum TransportMode: string
{
    use HasLabel;

    case Maritime = 'maritime';
    case Port = 'port';
    case Road = 'road';
}
