<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** Rôle d’un utilisateur dans sa structure. */
enum OrganizationRole: string
{
    use HasLabel;

    case Owner = 'owner';
    case Manager = 'manager';
    case Agent = 'agent';

    /** Soumettre, émettre et payer : titulaire ou gestionnaire (à confirmer par l’OIC). */
    public function canSubmit(): bool
    {
        return $this !== self::Agent;
    }
}
