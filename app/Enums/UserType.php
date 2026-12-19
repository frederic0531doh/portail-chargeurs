<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum UserType: string
{
    use HasLabel;

    case Shipper = 'shipper';
    case Staff = 'staff';
}
