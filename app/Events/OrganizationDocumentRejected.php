<?php

namespace App\Events;

use App\Enums\OrganizationDocumentKind;
use App\Models\Organization;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class OrganizationDocumentRejected implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly Organization $organization,
        public readonly OrganizationDocumentKind $kind,
        public readonly string $reason,
    ) {}
}
