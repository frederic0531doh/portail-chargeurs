<?php

namespace App\Actions\Staff;

use App\Actions\Staff\Concerns\LocksStaff;
use App\Enums\StaffRole;
use App\Exceptions\ActionRefused;
use App\Models\StaffRole as AssignedRole;
use App\Models\User;
use App\Notifications\Staff\StaffRolesChanged;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Nom, téléphone et rôles d'un agent, y compris les siens sauf `super_admin`. L'e-mail ne se change pas. */
class UpdateStaffMember
{
    use LocksStaff;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return CreateStaffMember::profileRules();
    }

    /**
     * @param  array<string, mixed>  $data  champs de rules(), contrôlés ici aussi ; `roles` : liste complète des rôles
     * @param  string|null  $fingerprint  User::staffFingerprint() de la page lue : l'envoi est refusé si la fiche a changé
     *                                    depuis. À fournir par tout écran.
     * @return bool faux si rien n'a changé
     */
    public function handle(User $agent, User $by, array $data, ?string $fingerprint = null): bool
    {
        Gate::forUser($by)->authorize('updateStaff', $agent);
        $data = Validator::make($data, self::rules())->validate();

        return DB::transaction(function () use ($agent, $by, $data, $fingerprint) {
            $this->lockAs($by, 'updateStaff', $agent);

            if ($fingerprint !== null && ! hash_equals($agent->staffFingerprint(), $fingerprint)) {
                throw ActionRefused::because('staff.outdated');
            }

            $rolesChanged = $this->updateRoles($agent, $by, array_values($data['roles']));
            $profileChanged = $this->updateProfile($agent, $by, Arr::only($data, ['name', 'phone']));

            return $rolesChanged || $profileChanged;
        });
    }

    /** @param  list<string>  $roles */
    private function updateRoles(User $agent, User $by, array $roles): bool
    {
        $current = $agent->staffRoles->map(fn (AssignedRole $assigned) => $assigned->role->value)->all();
        $added = array_values(array_diff($roles, $current));
        $removed = array_values(array_diff($current, $roles));

        if ($added === [] && $removed === []) {
            return false;
        }

        if ($by->is($agent) && in_array(StaffRole::SuperAdmin->value, $removed, true)) {
            throw ValidationException::withMessages(['roles' => __('domain.staff_own_super_admin')]);
        }

        $agent->staffRoles()->whereIn('role', $removed)->delete();
        $agent->staffRoles()->createMany(array_map(fn (string $role) => ['role' => $role], $added));
        $agent->load('staffRoles');

        $agent->logActivity('staff.roles_changed', ['added' => $added, 'removed' => $removed], $by);
        $agent->notify(new StaffRolesChanged(array_map(StaffRole::from(...), $roles)));

        return true;
    }

    /** @param  array<string, string|null>  $data */
    private function updateProfile(User $agent, User $by, array $data): bool
    {
        $agent->fill($data);
        $fields = array_keys($agent->getDirty());

        if ($fields === []) {
            return false;
        }

        $agent->save();
        $agent->logActivity('staff.updated', ['fields' => $fields], $by);

        return true;
    }
}
