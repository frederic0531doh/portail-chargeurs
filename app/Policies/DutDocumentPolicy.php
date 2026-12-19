<?php

namespace App\Policies;

use App\Enums\StaffRole;

class DutDocumentPolicy extends OrganizationOwnedPolicy
{
    protected function staffRoles(): array
    {
        return [StaffRole::DutOfficer];
    }
}
