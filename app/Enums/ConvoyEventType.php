<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum ConvoyEventType: string
{
    use HasLabel;

    case CheckpointPassed = 'checkpoint_passed';
    case LongStop = 'long_stop';
    case GeofenceExit = 'geofence_exit';
    case Arrived = 'arrived';
}
