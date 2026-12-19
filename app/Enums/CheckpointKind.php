<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum CheckpointKind: string
{
    use HasLabel;

    case City = 'city';
    case ControlPost = 'control_post';
    case Border = 'border';
    case Parking = 'parking';
}
