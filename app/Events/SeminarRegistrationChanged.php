<?php

namespace App\Events;

use App\Models\SeminarRegistration;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Étape de la vie d'une inscription, après l'enregistrement. `cancelled` (par le chargeur), `refused` (par l'OIC) et
 * `session_cancelled` mènent au même statut : `$change` les distingue.
 */
class SeminarRegistrationChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const REGISTERED = 'registered';

    public const CONFIRMED = 'confirmed';

    public const CANCELLED = 'cancelled';

    public const REFUSED = 'refused';

    public const SESSION_CANCELLED = 'session_cancelled';

    public const ATTENDED = 'attended';

    public const REMINDER = 'reminder';

    public const CERTIFICATE_READY = 'certificate_ready';

    /** @param  string|null  $reason  motif d'un refus ou de l'annulation de la session, communiqué au chargeur */
    public function __construct(public readonly SeminarRegistration $registration, public readonly string $change, public readonly ?string $reason = null) {}
}
