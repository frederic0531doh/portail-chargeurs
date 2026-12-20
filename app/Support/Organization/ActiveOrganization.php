<?php

namespace App\Support\Organization;

use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\User;

/**
 * Structure active, comparée à celle que l'écran affiche : elle a pu changer sur un autre appareil ou dans un autre
 * onglet. À appeler avant toute création ou lecture qui dépend de la structure active.
 */
final class ActiveOrganization
{
    public const REFUSED = 'organization.not_active';

    /** @param  string|null  $uuid  structure affichée ; null : l'appelant ne la connaît pas, aucun contrôle */
    public static function expect(User $user, ?string $uuid): Organization
    {
        $active = $user->currentOrganization();

        if ($uuid !== null && strtolower($uuid) !== $active->uuid) {
            throw new ActionRefused(409, self::REFUSED, __('domain.organization_not_active', ['organization' => $active->legal_name]),
                extra: ['active_organization' => $active->only(['uuid', 'legal_name'])]);
        }

        return $active;
    }
}
