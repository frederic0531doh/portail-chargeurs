<?php

namespace App\Support\Convoy;

use App\Enums\ConvoyStatus;
use App\Models\Convoy;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Boutons proposés au chargeur : droit donné par la policy et statut du convoi. Bloc `actions` de l'API, et écrans du
 * portail. Chaque action refait ces contrôles.
 */
final class ConvoyAbilities
{
    /** @return array{can_depart: bool, can_arrive: bool, can_cancel: bool, can_share: bool} */
    public static function for(?User $user, Convoy $convoy): array
    {
        $gate = Gate::forUser($user);
        $track = $gate->allows('track', $convoy);

        return [
            'can_depart' => $convoy->status === ConvoyStatus::Planned && $track,
            'can_arrive' => $convoy->status->canTransitionTo(ConvoyStatus::Arrived) && $track,
            'can_cancel' => $convoy->status->canTransitionTo(ConvoyStatus::Cancelled) && $track,
            'can_share' => $convoy->isActive() && $gate->allows('share', $convoy),
        ];
    }
}
