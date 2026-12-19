<?php

namespace App\Policies;

use App\Enums\StaffRole;

class FieldRequestPolicy extends OrganizationOwnedPolicy
{
    protected function staffRoles(): array
    {
        return [StaffRole::FieldOfficer];
    }
}
