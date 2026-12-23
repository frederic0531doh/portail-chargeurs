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

    /** Première demande refusée par l'agent (motif). */
    public const REFUSED = 'refused';

    /** Renouvellement demandé, clos par l'agent (motif). */
    public const RENEWAL_CLOSED = 'renewal_closed';

    /**
     * @param  string|null  $reason  motif d'une suspension, d'un refus ou d'une clôture, communiqué au chargeur
     * @param  bool  $requestClosed  la suspension a clos un renouvellement demandé
     */
    public function __construct(
        public readonly ShipperCard $card,
        public readonly string $change,
        public readonly ?string $reason = null,
        public readonly bool $requestClosed = false,
    ) {}
}
