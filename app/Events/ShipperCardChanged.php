<?php

namespace App\Events;

use App\Models\ShipperCard;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Étape de la vie d'une carte, après l'enregistrement. `active → active` est un renouvellement et `suspended → active`
 * une réactivation : `$change` les distingue, le statut seul ne suffit pas.
 */
class ShipperCardChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const REQUESTED = 'requested';

    public const RENEWAL_REQUESTED = 'renewal_requested';

    public const PAID = 'paid';

    public const ISSUED = 'issued';

    public const RENEWED = 'renewed';

    public const SUSPENDED = 'suspended';

    public const REACTIVATED = 'reactivated';

    public const EXPIRED = 'expired';

    /** @param  string|null  $reason  motif d'une suspension, communiqué au chargeur */
    public function __construct(public readonly ShipperCard $card, public readonly string $change, public readonly ?string $reason = null) {}
}
