<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum DevicePlatform: string
{
    use HasLabel;

    case Ios = 'ios';
    case Android = 'android';
}
