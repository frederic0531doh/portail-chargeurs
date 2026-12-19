<?php

namespace App\Policies;

use App\Enums\StaffRole;

class TicketPolicy extends OrganizationOwnedPolicy
{
    protected function staffRoles(): array
    {
        return [StaffRole::Support];
    }
}
