<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum ApiClientKind: string
{
    use HasLabel;

    case MobileApp = 'mobile_app';
    case Telemetry = 'telemetry';
    case Partner = 'partner';
}
