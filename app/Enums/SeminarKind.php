<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum SeminarKind: string
{
    use HasLabel;

    case Seminar = 'seminar';
    case Workshop = 'workshop';
    case Conference = 'conference';
}
