<?php

namespace App\Enums\Concerns;

use App\Enums\Contracts\Status;

trait IsStatus
{
    use HasLabel;

    public function canTransitionTo(Status $to): bool
    {
        return in_array($to, $this->transitions(), true);
    }
}
