<?php

namespace App\Policies;

use App\Enums\StaffRole;

class SeminarRegistrationPolicy extends OrganizationOwnedPolicy
{
    protected function staffRoles(): array
    {
        return [StaffRole::TrainingOfficer];
    }
}
