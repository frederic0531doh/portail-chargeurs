<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum ActivityChannel: string
{
    use HasLabel;

    case Web = 'web';
    case Api = 'api';
    case Admin = 'admin';
    case System = 'system';
}
