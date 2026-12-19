<?php

namespace App\Actions\Account;

use App\Enums\OrganizationRole;
use App\Enums\ShipperProfile;
use App\Events\ShipperRegistered;
use App\Exceptions\RegistrationClosed;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Inscription d'un chargeur : utilisateur titulaire et structure « en attente de vérification ». */
class RegisterShipper
{
    /** En production, les inscriptions attendent l'adresse et la version des conditions d'utilisation. */
    public static function isOpen(): bool
    {
        return ! app()->isProduction()
            || (Setting::isProvided('links.terms') && Setting::isProvided('terms_version'));
    }

    /**
     * À appeler avant la validation des champs, pour ne pas révéler si un e-mail existe déjà.
     *
     * @throws RegistrationClosed
     */
    public static function ensureOpen(): void
    {
        if (! self::isOpen()) {
            throw new RegistrationClosed;
        }
    }

    /**
     * Règles communes au web et à l'API.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            ...self::organizationRules(),
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', ...self::phoneRules()],
            'email' => self::emailRules(),
            'password' => ['required', 'string', 'max:255', Password::default()],
            'terms_accepted' => ['required', 'accepted'],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function organizationRules(?Organization $organization = null): array
    {
        return [
            'legal_name' => ['required', 'string', 'max:255'],
            'profile' => ['required', Rule::enum(ShipperProfile::class)],
            // Format du NCC et du RCCM : [à fournir] par l'OIC, seule la longueur est contrôlée.
            'ncc' => ['required', 'string', 'max:50', function (string $attribute, mixed $value, Closure $fail) use ($organization) {
                $taken = is_string($value) && Organization::query()
                    ->where('ncc', Organization::normalizeNcc($value))
                    ->when($organization, fn ($query) => $query->whereKeyNot($organization->getKey()))
                    ->exists();

                if ($taken) {
                    $fail('validation.unique')->translate();
                }
            }],
            'rccm' => ['required', 'string', 'max:100'],
        ];
    }

    /** @return array<int, mixed> */
    public static function emailRules(): array
    {
        return ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)];
    }

    /** @return array<int, string> */
    public static function phoneRules(): array
    {
        return ['string', 'max:30', 'regex:/^\+?[0-9][0-9 ().-]{6,}$/'];
    }

    /**
     * L’appelant émet ensuite `Illuminate\Auth\Events\Registered`, qui envoie l’e-mail de vérification
     * (Fortify le fait sur le web).
     *
     * @param  array<string, mixed>  $data  données validées par rules()
     */
    public function handle(array $data, string $locale): User
    {
        self::ensureOpen();

        return DB::transaction(function () use ($data, $locale) {
            $user = self::newAccount($data, $locale);
            $user->save();

            $organization = Organization::query()->create([
                'legal_name' => $data['legal_name'],
                'profile' => $data['profile'],
                'ncc' => $data['ncc'],
                'rccm' => $data['rccm'],
                'phone' => $data['phone'],
                'email' => $data['email'],
            ]);

            $organization->members()->attach($user, ['role' => OrganizationRole::Owner, 'accepted_at' => now()]);
            $organization->logActivity('organization.registered', by: $user);

            ShipperRegistered::dispatch($user, $organization);

            return $user;
        });
    }

    /**
     * Compte chargeur non enregistré, conditions d'utilisation acceptées maintenant. Commun à l'inscription et à
     * l'invitation d'un membre (RegisterInvitedMember).
     *
     * @param  array<string, mixed>  $data
     */
    public static function newAccount(array $data, string $locale): User
    {
        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => $data['password'],
            'locale' => $locale,
        ]);

        return $user->forceFill([
            'terms_accepted_at' => now(),
            'terms_version' => Setting::get('terms_version'), // null : texte [à fournir] par l'OIC
        ]);
    }
}
