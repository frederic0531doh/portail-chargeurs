<?php

namespace App\Listeners;

use App\Enums\StaffRole;
use App\Enums\UserType;
use App\Events\TicketChanged;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Ticket\TicketRequesterMail;
use App\Notifications\Ticket\TicketToHandle;
use App\Notifications\Ticket\TicketUpdated;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Demandeur : chargeur actif (base, e-mail, push), sinon e-mail seul à l'adresse du ticket (lien signé pour un invité).
 * Agents : `support` actifs à l'ouverture ; à une réponse du demandeur, l'agent assigné s'il garde son rôle, sinon tous.
 * Sans agent `support` actif, les super administrateurs.
 */
class NotifyTicketParties
{
    private const FOR_REQUESTER = [TicketChanged::OPENED, TicketChanged::ANSWERED, TicketChanged::IN_PROGRESS, TicketChanged::RESOLVED, TicketChanged::AUTO_CLOSED];

    public function handle(TicketChanged $event): void
    {
        $ticket = $event->ticket->withoutRelations();

        if (in_array($event->change, self::FOR_REQUESTER, true)) {
            $this->notifyRequester($ticket, $event);
        }

        $agents = match ($event->change) {
            TicketChanged::OPENED => $this->agents(),
            TicketChanged::REPLIED => $this->assigneeOrAgents($ticket),
            TicketChanged::ASSIGNED => $this->assignee($ticket)->reject(fn (User $agent) => $agent->is($event->by)),
            default => new Collection,
        };

        Notification::send($agents, new TicketToHandle($ticket, $event->change));
    }

    private function notifyRequester(Ticket $ticket, TicketChanged $event): void
    {
        $user = $ticket->user_id ? User::query()->where('is_active', true)->find($ticket->user_id) : null;
        $body = $event->message?->body;

        if ($user) {
            $user->notify(new TicketUpdated($ticket, $event->change, $body));

            return;
        }

        Notification::route('mail', $ticket->email)->notify((new TicketRequesterMail($ticket, $event->change, $body))->locale($ticket->locale ?? 'fr'));
    }

    /** @return Collection<int, User> */
    private function assigneeOrAgents(Ticket $ticket): Collection
    {
        $assignee = $this->assignee($ticket);

        return $assignee->isNotEmpty() ? $assignee : $this->agents();
    }

    /** @return Collection<int, User> */
    private function assignee(Ticket $ticket): Collection
    {
        $assignee = $ticket->assigned_to ? User::query()->with('staffRoles')->find($ticket->assigned_to) : null;

        return new Collection($assignee?->hasStaffRole(StaffRole::Support) ? [$assignee] : []);
    }

    /** @return Collection<int, User> */
    private function agents(): Collection
    {
        $query = fn (array $roles) => User::query()->where(['type' => UserType::Staff, 'is_active' => true])
            ->whereHas('staffRoles', fn ($staffRoles) => $staffRoles->whereIn('role', $roles))->get();

        $agents = $query([StaffRole::Support]);

        return $agents->isNotEmpty() ? $agents : $query([StaffRole::SuperAdmin]);
    }
}
