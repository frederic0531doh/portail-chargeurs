<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum TruckType: string
{
    use HasLabel;

    case ContainerCarrier = 'container_carrier';
    case Flatbed = 'flatbed';
    case Tipper = 'tipper';
    case Tanker = 'tanker';
    case Reefer = 'reefer';
}
