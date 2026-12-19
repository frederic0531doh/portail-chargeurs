<?php

namespace App\Actions\Organization;

use App\Actions\Account\RegisterShipper;
use App\Actions\Organization\Concerns\LocksOrganization;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Coordonnées de la structure : aucune n'est contrôlée par l'OIC, le statut ne change pas. */
class UpdateOrganizationContact
{
    use LocksOrganization;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'required', ...RegisterShipper::phoneRules()],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255'],
        ];
    }

    /** @param  array<string, mixed>  $data  seuls les champs présents changent ; toute autre clé est ignorée */
    public function handle(Organization $organization, User $user, array $data): Organization
    {
        Gate::forUser($user)->authorize('updateContact', $organization);
        $data = Validator::make($data, self::rules())->validate();

        if (isset($data['email'])) {
            $data['email'] = Str::lower($data['email']);
        }

        return DB::transaction(function () use ($organization, $user, $data) {
            $this->lockAs($user, 'updateContact', $organization)->fill($data);
            $fields = array_keys($organization->getDirty());

            if ($fields !== []) {
                $organization->save();
                $organization->logActivity('organization.updated', ['fields' => $fields], $user);
            }

            return $organization;
        });
    }
}
