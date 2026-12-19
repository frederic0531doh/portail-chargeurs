<?php

namespace App\Actions\Organization;

use App\Actions\Account\RegisterShipper;
use App\Actions\Organization\Concerns\LocksOrganization;
use App\Enums\VerificationStatus;
use App\Events\OrganizationStatusChanged;
use App\Exceptions\InvalidTransition;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** rejected → pending : le chargeur corrige sa structure et la renvoie. */
class ResubmitOrganization
{
    use LocksOrganization;

    /** @return array<string, array<int, mixed>> */
    public static function rules(Organization $organization): array
    {
        return RegisterShipper::organizationRules($organization);
    }

    /** @param  array<string, mixed>  $data */
    public function handle(Organization $organization, User $shipper, array $data): Organization
    {
        Gate::forUser($shipper)->authorize('resubmit', $organization);
        $data = Validator::make($data, self::rules($organization))->validate();

        return $this->withUniqueNcc(fn () => DB::transaction(function () use ($organization, $shipper, $data) {
            $from = $this->lockAs($shipper, 'resubmit', $organization)->verification_status;

            if ($from !== VerificationStatus::Rejected) {
                // verified → pending existe aussi, mais seulement par ChangeOrganizationIdentity.
                throw new InvalidTransition($organization, $from, VerificationStatus::Pending);
            }

            $organization->transitionTo(VerificationStatus::Pending, $shipper, attributes: [
                ...Arr::only($data, Organization::CONTROLLED),
                'rejection_reason' => null,
            ]);

            OrganizationStatusChanged::dispatch($organization);

            return $organization;
        }));
    }
}
