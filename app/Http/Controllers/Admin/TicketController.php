<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Ticket\AddTicketNote;
use App\Actions\Ticket\AnswerTicket;
use App\Actions\Ticket\AssignTicket;
use App\Actions\Ticket\ResolveTicket;
use App\Actions\Ticket\TakeTicket;
use App\Enums\StaffRole;
use App\Enums\TicketStatus;
use App\Enums\UserType;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AnswerTicketRequest;
use App\Http\Requests\Admin\AssignTicketRequest;
use App\Http\Requests\Admin\TicketNoteRequest;
use App\Models\ActivityLog;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Policies\TicketPolicy;
use App\Support\Admin\QueueCounts;
use App\Support\Admin\RecordAction;
use App\Support\Admin\TableSort;
use App\Support\Admin\TicketEvent;
use App\Support\Admin\TicketQueue;
use App\Support\Files\PrivateFile;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Assistance (rôle support) : file des tickets, fil complet avec les notes internes, prise en charge, assignation,
 * réponse, note interne et résolution (App\Actions\Ticket). Un refus du domaine revient sur la fiche avec son message.
 * Délais cibles de réponse : [à fournir] par l'OIC.
 */
class TicketController extends Controller
{
    private const PER_PAGE = 25;

    public const UNASSIGNED = 'aucun';

    public const MINE = 'moi';

    public function index(Request $request): View
    {
        $user = $request->user();
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $tab = TicketQueue::tryFrom($filter('statut')) ?? TicketQueue::Received;
        [$column, $direction] = $tab->defaultSort();
        $sort = TableSort::from($request, ['created_at', 'updated_at'], $column, $direction);
        $service = $filter('service');
        $agent = $filter('agent');
        $term = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filter('q'));

        $tickets = Ticket::query()
            ->with(['organization:id,uuid,legal_name', 'service:id,slug,title_fr', 'assignee:id,uuid,name'])
            ->tap(fn (Builder $query) => $tab->filter($query, $user))
            ->when($service !== '', fn (Builder $query) => $query->whereHas('service', fn (Builder $services) => $services->where('slug', $service)))
            ->when($agent === self::UNASSIGNED, fn (Builder $query) => $query->whereNull('assigned_to'))
            ->when($agent === self::MINE, fn (Builder $query) => $query->where('assigned_to', $user->getKey()))
            ->when(! in_array($agent, ['', self::UNASSIGNED, self::MINE], true), fn (Builder $query) => $query->whereHas('assignee', fn (Builder $users) => $users->where('uuid', $agent)))
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereRaw("reference like ? escape '!'", ["%{$term}%"])
                ->orWhereRaw("subject like ? escape '!'", ["%{$term}%"])
                ->orWhereRaw("email like ? escape '!'", ["%{$term}%"])));

        return view('admin.tickets.index', [
            'tickets' => $sort->apply($tickets)->paginate(self::PER_PAGE)->withQueryString(),
            'tab' => $tab,
            'counts' => TicketQueue::counts($user),
            'sort' => $sort,
            'service' => $service,
            'services' => Service::query()->orderBy('position')->pluck('title_fr', 'slug')->all(),
            'agent' => $agent,
            'agents' => [
                self::MINE => 'Mes tickets',
                self::UNASSIGNED => 'Sans agent',
                ...User::query()->whereIn('id', Ticket::query()->whereNotNull('assigned_to')->select('assigned_to'))
                    ->orderBy('name')->get(['id', 'uuid', 'name', 'is_active'])
                    ->mapWithKeys(fn (User $assignee) => [$assignee->uuid => $assignee->name.($assignee->is_active ? '' : ' (compte désactivé)')]),
            ],
            'target' => TicketQueue::targetHours(),
        ]);
    }

    public function show(Request $request, Ticket $ticket): View
    {
        $ticket->load([
            'organization:id,uuid,legal_name,ncc', 'user:id,name,email,phone', 'service:id,slug,title_fr', 'assignee:id,uuid,name,is_active',
            'messages' => fn ($query) => $query->with('user:id,name,type')->orderBy('id'), 'statusHistories.user',
        ]);
        $events = ActivityLog::query()->with('user')->whereMorphedTo('subject', $ticket)
            ->whereIn('action', TicketEvent::cases())->latest('id')->limit(50)->get();
        $next = TicketQueue::after($ticket);

        return view('admin.tickets.show', [
            'ticket' => $ticket,
            'actions' => $this->actions($ticket, $request->user()),
            'canAnswer' => $ticket->status->isOpen() && $request->user()->can('answer', $ticket),
            'canNote' => $request->user()->can('addNote', $ticket),
            'next' => $next ? route('admin.tickets.show', $next) : null,
            'events' => $events,
            'agentNames' => User::query()->whereIn('uuid', $events->map(fn (ActivityLog $log) => $log->changes['assignee'] ?? null)->filter(is_string(...)))
                ->pluck('name', 'uuid')->all(),
            'target' => TicketQueue::targetHours(),
            'attachmentMaxKb' => (int) config('portail.tickets.attachment_max_kb'),
            'bodyMax' => (int) config('portail.tickets.body_max'),
        ]);
    }

    public function take(Request $request, Ticket $ticket, TakeTicket $action): RedirectResponse
    {
        return $this->run($ticket, fn () => $action->handle($ticket, $request->user()),
            fn () => "Ticket {$ticket->reference} pris en charge : il vous est confié.");
    }

    /** Refus `ticket.invalid_assignee` (agent non admissible) et `ticket.closed`. */
    public function assign(AssignTicketRequest $request, Ticket $ticket, AssignTicket $action): RedirectResponse
    {
        $assignee = $request->assignee();

        return $this->run($ticket, fn () => $action->handle($ticket, $request->user(), $assignee),
            fn () => "Ticket {$ticket->reference} confié à {$assignee->name}".($assignee->is($request->user()) ? '.' : ', qui en est prévenu.'));
    }

    /** Refus `ticket.closed`. */
    public function answer(AnswerTicketRequest $request, Ticket $ticket, AnswerTicket $action): RedirectResponse
    {
        return $this->run($ticket, fn () => $action->handle($ticket, $request->user(), $request->validated('body'), $request->file('attachment')),
            fn () => 'Réponse envoyée. '.($ticket->isGuest() ? 'Le demandeur la reçoit par e-mail.' : 'Le demandeur la lit dans son espace et en est prévenu.'));
    }

    public function note(TicketNoteRequest $request, Ticket $ticket, AddTicketNote $action): RedirectResponse
    {
        return $this->run($ticket, fn () => $action->handle($ticket, $request->user(), $request->validated('body')),
            fn () => 'Note interne ajoutée. Elle n’est visible que des agents de l’OIC.');
    }

    /** Refus `ticket.invalid_transition` (ticket déjà résolu ou clôturé). */
    public function resolve(Request $request, Ticket $ticket, ResolveTicket $action): RedirectResponse
    {
        return $this->run($ticket, fn () => $action->handle($ticket, $request->user()),
            fn () => "Ticket {$ticket->reference} marqué résolu. Le demandeur en est prévenu ; sans réponse de sa part, il sera clôturé dans "
                .(int) config('portail.tickets.auto_close_days').' jours.');
    }

    /** Pièce jointe de l'ouverture. */
    public function attachment(Ticket $ticket): StreamedResponse
    {
        Gate::authorize('view', $ticket);
        abort_unless($ticket->hasAttachment(), 404);

        return PrivateFile::download($ticket->attachment_path, (string) $ticket->attachment_name);
    }

    /** Pièce jointe d'un message du fil. */
    public function messageAttachment(Ticket $ticket, string $message): StreamedResponse
    {
        Gate::authorize('view', $ticket);
        $message = $ticket->messages()->where('uuid', $message)->firstOrFail();
        abort_unless($message->hasAttachment(), 404);

        return PrivateFile::download($message->attachment_path, (string) $message->attachment_name);
    }

    /**
     * @param  callable(): mixed  $action
     * @param  callable(): string  $success
     */
    private function run(Ticket $ticket, callable $action, callable $success): RedirectResponse
    {
        $response = redirect()->route('admin.tickets.show', $ticket);

        try {
            $action();
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        Cache::forget(QueueCounts::CACHE_KEY);

        return $response->with('success', $success());
    }

    /** @return list<RecordAction> */
    private function actions(Ticket $ticket, User $user): array
    {
        if (! $ticket->status->isOpen()) {
            return [];
        }

        $mine = $ticket->assigned_to === $user->getKey();
        $agents = self::assignableAgents()
            ->reject(fn (User $agent) => $agent->getKey() === $ticket->assigned_to)
            ->mapWithKeys(fn (User $agent) => [$agent->uuid => $agent->name.($agent->is($user) ? ' (vous)' : '')])->all();

        return [
            ...! $mine || $ticket->status === TicketStatus::Received ? [RecordAction::permitted('take', $ticket->assigned_to && ! $mine ? 'Reprendre le ticket' : 'Prendre en charge',
                route('admin.tickets.take', $ticket), $ticket, 'take', 'primary',
                confirm: $ticket->assigned_to && ! $mine ? 'Le ticket est confié à '.($ticket->assignee?->name ?? 'un autre agent').' : il vous sera confié à sa place.' : null)] : [],
            ...$agents === [] ? [] : [RecordAction::permitted('assign', $ticket->assigned_to ? 'Confier à un autre agent' : 'Assigner', route('admin.tickets.assign', $ticket), $ticket, 'assign',
                confirm: 'L’agent choisi est prévenu (base et e-mail).'.($ticket->status === TicketStatus::Received ? ' Le ticket passe « En cours ».' : ''),
                form: 'admin.tickets.partials.agent-field', formData: ['agents' => $agents])],
            RecordAction::transition('resolve', 'Marquer résolu', route('admin.tickets.resolve', $ticket), $ticket, 'resolve', TicketStatus::Resolved, 'success',
                confirm: 'Le demandeur est prévenu. S’il répond, le ticket repasse « En cours » ; sinon, il est clôturé au bout de '
                    .(int) config('portail.tickets.auto_close_days').' jours.'),
        ];
    }

    /**
     * Agents à qui confier un ticket : comptes d'agents actifs qui passent TicketPolicy::canBeAssigned().
     *
     * @return Collection<int, User>
     */
    public static function assignableAgents(): Collection
    {
        return User::query()->where(['type' => UserType::Staff, 'is_active' => true])
            ->whereHas('staffRoles', fn (Builder $query) => $query->whereIn('role', [StaffRole::Support, StaffRole::SuperAdmin]))
            ->with('staffRoles')->orderBy('name')->get()
            ->filter(fn (User $agent) => TicketPolicy::canBeAssigned($agent))->values();
    }
}
