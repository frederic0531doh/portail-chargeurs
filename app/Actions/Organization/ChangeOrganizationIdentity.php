<?php

namespace App\Actions\Organization;

use App\Actions\Account\RegisterShipper;
use App\Actions\Organization\Concerns\LocksOrganization;
use App\Actions\Organization\Concerns\ReopensDocuments;
use App\Enums\VerificationStatus;
use App\Events\OrganizationStatusChanged;
use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * verified → pending : une information contrôlée change, la structure est vérifiée de nouveau. Ni envoi ni paiement
 * d'ici là : le titulaire l'accepte explicitement. Ses pièces acceptées sont à contrôler de nouveau. Une
 * structure refusée passe par ResubmitOrganization.
 */
class ChangeOrganizationIdentity
{
    use LocksOrganization, ReopensDocuments;

    /** @return array<string, array<int, mixed>> */
    public static function rules(Organization $organization): array
    {
        return [
            ...RegisterShipper::organizationRules($organization),
            'reverification_accepted' => ['required', 'accepted'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    public function handle(Organization $organization, User $owner, array $data): Organization
    {
        Gate::forUser($owner)->authorize('changeIdentity', $organization);
        $data = Validator::make($data, self::rules($organization))->validate();

        return $this->withUniqueNcc(fn () => DB::transaction(function () use ($organization, $owner, $data) {
            $this->lockAs($owner, 'changeIdentity', $organization);

            if ($organization->verification_status !== VerificationStatus::Verified) {
                throw ActionRefused::because('organization.identity_locked', ['status' => $organization->verification_status->label()]);
            }

            $organization->fill(Arr::only($data, Organization::CONTROLLED));
            $fields = array_keys($organization->getDirty());

            if ($fields === []) {
                return $organization; // rien à vérifier de nouveau
            }

            $organization->transitionTo(VerificationStatus::Pending, $owner, attributes: ['verified_at' => null, 'verified_by' => null]);
            $this->reopenDocuments($organization, $owner);
            $organization->logActivity('organization.updated', ['fields' => $fields], $owner);
            OrganizationStatusChanged::dispatch($organization);

            return $organization;
        }));
    }
}
