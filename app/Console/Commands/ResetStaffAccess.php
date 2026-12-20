<?php

namespace App\Console\Commands;

use App\Actions\Staff\ResetStaffTwoFactor;
use App\Actions\Staff\SendStaffPasswordReset;
use App\Enums\UserType;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Dernier recours, quand aucun super administrateur ne peut agir depuis l'administration. */
class ResetStaffAccess extends Command
{
    protected $signature = 'portail:reset-staff-access
        {email : adresse e-mail de l’agent OIC}
        {--password : envoyer un lien pour choisir un nouveau mot de passe}
        {--two-factor : retirer la double authentification}
        {--reason= : motif, inscrit au journal (demandé s’il est absent)}';

    protected $description = 'Réinitialise les accès d’un agent OIC (dernier recours). N’affiche ni mot de passe, ni clé, ni lien.';

    public function handle(SendStaffPasswordReset $sendPasswordReset, ResetStaffTwoFactor $resetTwoFactor): int
    {
        $password = (bool) $this->option('password');
        $twoFactor = (bool) $this->option('two-factor');

        if (! $password && ! $twoFactor) {
            return $this->refuse('Précisez --password, --two-factor ou les deux.');
        }

        $agent = User::query()->where(['email' => Str::lower(trim($this->argument('email'))), 'type' => UserType::Staff])->first();

        if (! $agent) {
            return $this->refuse('Aucun agent de l’OIC n’a cette adresse.');
        }

        if ($password && ! $agent->is_active) {
            return $this->refuse(__('domain.staff_disabled'));
        }

        if ($twoFactor && $agent->two_factor_secret === null) {
            return $this->refuse(__('domain.staff_two_factor_absent'));
        }

        $reason = trim((string) ($this->option('reason') ?? $this->ask('Motif (inscrit au journal)')));
        $validator = Validator::make(['reason' => $reason], ResetStaffTwoFactor::rules());

        if ($validator->fails()) {
            return $this->refuse($validator->errors()->first());
        }

        $this->line("Agent : {$agent->name} ({$agent->email})".($agent->is_active ? '' : ', compte désactivé'));
        $this->line('- fermer toutes ses sessions');

        if ($twoFactor) {
            $this->line('- retirer sa double authentification, à réactiver à la prochaine connexion');
        }

        if ($password) {
            $this->line('- lui envoyer un lien pour choisir un nouveau mot de passe');
        }

        if (! $this->confirm('Confirmer ?')) {
            return $this->refuse('Abandon : rien n’a été modifié.');
        }

        DB::transaction(function () use ($agent, $reason, $password, $twoFactor, $sendPasswordReset, $resetTwoFactor) {
            if ($twoFactor) {
                $resetTwoFactor->handleFromServer($agent, $reason);
            }

            if ($password) {
                $sendPasswordReset->handleFromServer($agent, $reason);
            }
        });

        $this->info('Accès réinitialisés et inscrits au journal. L’agent est prévenu par e-mail (file d’attente).');

        return self::SUCCESS;
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
