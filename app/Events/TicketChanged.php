<?php

namespace App\Events;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Étape de la vie d'un ticket, après l'enregistrement. Une note interne ne déclenche jamais cet événement : `$message`
 * est toujours un message visible par le demandeur.
 */
class TicketChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** Ouverture : accusé de réception au demandeur, agents de l'assistance. */
    public const OPENED = 'opened';

    /** Réponse du demandeur (rouvre un ticket résolu) : agents. */
    public const REPLIED = 'replied';

    /** Réponse visible d'un agent : demandeur. */
    public const ANSWERED = 'answered';

    /** Prise en charge (`received` → `in_progress`) : demandeur. */
    public const IN_PROGRESS = 'in_progress';

    public const RESOLVED = 'resolved';

    /** Clos par le demandeur : personne n'est prévenu. */
    public const CLOSED = 'closed';

    /** Clos par le système après le délai sans réponse : demandeur. */
    public const AUTO_CLOSED = 'auto_closed';

    /** Confié à un agent : l'agent désigné, s'il n'est pas l'auteur. */
    public const ASSIGNED = 'assigned';

    public function __construct(
        public readonly Ticket $ticket,
        public readonly string $change,
        public readonly ?TicketMessage $message = null,
        public readonly ?User $by = null,
    ) {}
}
