<?php

namespace App\Support\Ticket;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Boutons d'un ticket côté demandeur : policy et statut, comme les actions. Invité : `$user` nul (lien signé vérifié). */
final class TicketAbilities
{
    /** @return array{can_reply: bool, can_close: bool} */
    public static function for(?User $user, Ticket $ticket): array
    {
        $open = $ticket->status->isOpen();
        $gate = $user ? Gate::forUser($user) : null;

        return [
            'can_reply' => $open && ($gate ? $gate->allows('reply', $ticket) : $ticket->isGuest()),
            'can_close' => $open && ($gate ? $gate->allows('close', $ticket) : $ticket->isGuest()),
        ];
    }
}
