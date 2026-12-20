<?php

namespace App\Events;

use App\Models\Organization;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class OrganizationStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param  bool  $reactivated  retour à `verified` après une suspension, et non une vérification */
    public function __construct(
        public readonly Organization $organization,
        public readonly ?string $reason = null,
        public readonly bool $reactivated = false,
    ) {}
}
