<?php

namespace Database\Seeders;

use App\Enums\StaffRole;
use App\Enums\UserType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/** Super administrateur lu dans PORTAIL_ADMIN_EMAIL et PORTAIL_ADMIN_PASSWORD. Un compte existant n'est pas modifié. */
class StaffSeeder extends Seeder
{
    public function run(): void
    {
        $email = Str::lower(trim((string) config('portail.admin.email')));
        $password = (string) config('portail.admin.password');

        if ($email === '' || $password === '') {
            $this->command?->warn('Super administrateur non créé : PORTAIL_ADMIN_EMAIL ou PORTAIL_ADMIN_PASSWORD est vide.');

            return;
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing) {
            if (! $existing->isStaff()) {
                $this->command?->warn('Super administrateur non créé : cette adresse appartient déjà à un chargeur.');
            }

            return;
        }

        if (Validator::make(['password' => $password], ['password' => Password::default()])->fails()) {
            if (app()->isProduction()) {
                $this->command?->error('Super administrateur non créé : PORTAIL_ADMIN_PASSWORD ne respecte pas la règle des mots de passe.');

                return;
            }

            $this->command?->warn('PORTAIL_ADMIN_PASSWORD ne respecte pas la règle des mots de passe : refusé en production.');
        }

        $admin = new User(['name' => 'Super administrateur', 'email' => $email, 'password' => $password]);
        $admin->forceFill(['type' => UserType::Staff, 'email_verified_at' => now()])->save();
        $admin->staffRoles()->create(['role' => StaffRole::SuperAdmin]);
    }
}
