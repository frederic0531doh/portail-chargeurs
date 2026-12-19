<?php

namespace App\Actions\Organization;

use App\Actions\Account\RegisterShipper;
use App\Enums\VerificationStatus;
use App\Events\OrganizationStatusChanged;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** rejected → pending : le chargeur corrige sa structure et la renvoie. */
class ResubmitOrganization
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(Organization $organization): array
    {
        return RegisterShipper::organizationRules($organization);
    }

    /** @param  array<string, mixed>  $data  données validées par rules() */
    public function handle(Organization $organization, User $shipper, array $data): Organization
    {
        Gate::forUser($shipper)->authorize('resubmit', $organization);

        return DB::transaction(function () use ($organization, $shipper, $data) {
            $organization->transitionTo(VerificationStatus::Pending, $shipper, attributes: [
                ...Arr::only($data, ['legal_name', 'profile', 'ncc', 'rccm']),
                'rejection_reason' => null,
            ]);

            OrganizationStatusChanged::dispatch($organization);

            return $organization;
        });
    }
}
