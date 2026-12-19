<?php

namespace App\Policies;

use App\Enums\StaffRole;

class FreightOfferPolicy extends OrganizationOwnedPolicy
{
    protected function staffRoles(): array
    {
        return [StaffRole::FreightManager];
    }
}
