<?php

namespace App\Actions\Staff\Concerns;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;

/** Actions sur les accès d'un agent, avec un motif inscrit au journal. */
trait ResetsStaffAccess
{
    use LocksStaff;

    /** @return array<string, array<int, string>> */
    public static function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:2000']];
    }

    /** Le motif est contrôlé ici aussi : il est obligatoire sur tous les canaux. */
    private function validReason(string $reason): string
    {
        return Validator::make(['reason' => trim($reason)], self::rules())->validate()['reason'];
    }

    /** Sans super administrateur : réservé à la commande `portail:reset-staff-access`, pour un agent. */
    private function ensureServerCommand(User $agent): void
    {
        if (! app()->runningInConsole() || ! $agent->isStaff()) {
            throw new AuthorizationException;
        }
    }

    /** Verrouille l'agent, et revérifie le droit de celui qui agit (null : commande du serveur). */
    private function lockForReset(User $agent, ?User $by, string $ability): void
    {
        $by ? $this->lockAs($by, $ability, $agent) : $this->lock($agent);
    }
}
