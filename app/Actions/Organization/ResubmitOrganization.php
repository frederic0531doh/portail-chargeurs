<?php

namespace App\Actions\Organization;

use App\Actions\Account\RegisterShipper;
use App\Actions\Organization\Concerns\LocksOrganization;
use App\Actions\Organization\Concerns\ReopensDocuments;
use App\Enums\VerificationStatus;
use App\Events\OrganizationStatusChanged;
use App\Exceptions\InvalidTransition;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * rejected → pending : le chargeur corrige sa structure et la renvoie. Si une information contrôlée change, ses pièces
 * acceptées sont à contrôler de nouveau.
 */
class ResubmitOrganization
{
    use LocksOrganization, ReopensDocuments;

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

            $organization->fill(Arr::only($data, Organization::CONTROLLED));
            $identityChanged = $organization->isDirty(Organization::CONTROLLED);
            $organization->transitionTo(VerificationStatus::Pending, $shipper, attributes: ['rejection_reason' => null]);

            if ($identityChanged) {
                $this->reopenDocuments($organization, $shipper);
            }

            OrganizationStatusChanged::dispatch($organization);

            return $organization;
        }));
    }
}
