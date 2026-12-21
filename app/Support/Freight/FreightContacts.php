<?php

namespace App\Support\Freight;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Coordonnées d'une partie de la Bourse de Fret (structure qui publie ou qui propose) : montrées seulement si la
 * structure active du lecteur est vérifiée (`viewFreightContacts`). Coordonnées de la structure, jamais d'un utilisateur.
 */
final class FreightContacts
{
    public static function visibleTo(?User $user): bool
    {
        $active = $user?->currentOrganization();

        return $active !== null && Gate::forUser($user)->allows('viewFreightContacts', $active);
    }

    /** @return array{legal_name: string, phone: ?string, email: ?string, city: ?string}|null */
    public static function for(?User $user, Organization $party): ?array
    {
        return self::visibleTo($user) ? $party->only(['legal_name', 'phone', 'email', 'city']) : null;
    }
}
