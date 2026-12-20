<?php

namespace App\Actions\Staff;

use App\Actions\Account\RegisterShipper;
use App\Actions\Staff\Concerns\LocksStaff;
use App\Actions\Staff\Concerns\SendsActivationLink;
use App\Enums\StaffRole;
use App\Enums\UserType;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Crée le compte d'un agent de l'OIC. Personne ne connaît son mot de passe : l'agent le choisit par le lien reçu, puis
 * active la double authentification (EnsureTwoFactorConfirmed).
 */
class CreateStaffMember
{
    use LocksStaff, SendsActivationLink;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            ...self::profileRules(),
            'email' => ['bail', 'required', 'string', 'email', 'max:255', function (string $attribute, mixed $value, Closure $fail) {
                if (User::query()->where('email', Str::lower(trim($value)))->exists()) {
                    $fail(__('domain.staff_email_taken'));
                }
            }],
        ];
    }

    /**
     * Champs communs à la création et à la modification.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function profileRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', ...RegisterShipper::phoneRules()],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['bail', 'required', 'string', 'distinct', Rule::enum(StaffRole::class)],
        ];
    }

    /** @param  array<string, mixed>  $data  champs de rules(), contrôlés ici aussi ; `roles` : valeurs de StaffRole */
    public function handle(User $by, array $data): User
    {
        Gate::forUser($by)->authorize('createStaff', User::class);
        $data = Validator::make($data, self::rules())->validate();

        try {
            return DB::transaction(fn () => $this->create($by, $data));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('domain.staff_email_taken')]); // pris depuis la validation
        }
    }

    /** @param  array<string, mixed>  $data */
    private function create(User $by, array $data): User
    {
        $this->lock($by);
        Gate::forUser($by)->authorize('createStaff', User::class);
        $roles = array_values($data['roles']);

        $agent = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => Str::random(64),
        ]);
        $agent->forceFill(['type' => UserType::Staff])->save();
        $agent->staffRoles()->createMany(array_map(fn (string $role) => ['role' => $role], $roles));

        $agent->logActivity('staff.created', ['roles' => $roles], $by);
        $this->sendActivationLink($agent);

        return $agent;
    }
}
