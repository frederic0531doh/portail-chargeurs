<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum PublicationKind: string
{
    use HasLabel;

    case Bulletin = 'bulletin';
    case Study = 'study';
    case Report = 'report';
}
