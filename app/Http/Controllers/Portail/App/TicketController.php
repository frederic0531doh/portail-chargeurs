<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Ticket\CloseTicket;
use App\Actions\Ticket\OpenTicket;
use App\Actions\Ticket\ReplyToTicket;
use App\Enums\TicketStatus;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\Catalog;
use App\Http\Controllers\Portail\Support\TicketScreen;
use App\Http\Requests\Portail\Ticket\ReplyTicketRequest;
use App\Http\Requests\Portail\Ticket\StoreTicketRequest;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Support\Files\PrivateFile;
use App\Support\Organization\ActiveOrganization;
use App\Support\Ticket\TicketAbilities;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Assistance de l'espace chargeur (pas de maquette : déclinée des fiches de dossier). Liste des tickets de la structure
 * active, ouverture, fiche (`/espace/assistance/{uuid}`, l'adresse des e-mails), réponse et clôture. Les droits
 * viennent de TicketPolicy (404 hors des structures de la personne) et les boutons de TicketAbilities.
 */
class TicketController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $filter = $request->query('statut');
        abort_unless($filter === null || (is_string($filter) && isset(TicketScreen::FILTERS[$filter])), 404);

        $search = $request->query('recherche');
        $search = is_string($search) ? Str::limit(trim(mb_scrub($search)), 100, '') : '';

        $organization = $request->user()->currentOrganization();
        $query = $organization->tickets()->with('service');

        if ($filter !== null) {
            $query->whereIn('status', TicketScreen::FILTERS[$filter]);
        }

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($where) => $where->where('reference', 'like', $like)->orWhere('subject', 'like', $like));
        }

        $list = $query->latest('updated_at')->latest('id')->paginate(TicketScreen::PER_PAGE)
            ->appends(array_filter(['statut' => $filter, 'recherche' => $search]));

        if ($list->isEmpty() && $list->currentPage() > 1) {
            return redirect($list->url($list->lastPage()));
        }

        return view('portail.app.tickets.index', [
            'organization' => $organization, 'list' => $list, 'filter' => $filter, 'search' => $search,
        ]);
    }

    /** `?service=` : slug d'une fiche publiée, présélectionné (lien « Créer un ticket » d'une fiche service). */
    public function create(Request $request, Catalog $catalog): View
    {
        $organization = $request->user()->currentOrganization();
        Gate::authorize('create', [Ticket::class, $organization]);
        $options = TicketScreen::serviceOptions($catalog, __('portail.tickets.create.service_none'));
        $service = $request->query('service');

        return view('portail.app.tickets.create', [
            'organization' => $organization,
            'services' => $options,
            'service' => is_string($service) && isset($options[$service]) ? $service : '',
        ]);
    }

    /** La route vérifie déjà la structure affichée (CheckShownOrganization) ; une limite atteinte rouvre le formulaire. */
    public function store(StoreTicketRequest $request, OpenTicket $open): RedirectResponse
    {
        $user = $request->user();

        try {
            $ticket = $open->handle($user, ActiveOrganization::expect($user, $request->input('organization')),
                $request->safe()->only(['service', 'subject', 'body']), $request->file('attachment'));
        } catch (ActionRefused $refused) {
            if ($refused->errorCode === ActiveOrganization::REFUSED) {
                throw $refused;
            }

            return to_route('app.tickets.create')->withInput($request->only(['service', 'subject', 'body']))->with('error', $refused->getMessage());
        }

        return to_route('app.tickets.show', $ticket)->with('success', __('portail.tickets.flash.opened', ['reference' => $ticket->reference]));
    }

    public function show(Request $request, Ticket $ticket): View
    {
        $ticket->load(['organization', 'service']);

        return view('portail.app.tickets.show', [
            'ticket' => $ticket,
            'can' => TicketAbilities::for($request->user(), $ticket),
            'thread' => TicketScreen::thread($ticket, $request->user(),
                fn () => route('app.tickets.attachment', $ticket),
                fn (TicketMessage $message) => route('app.tickets.messages.attachment', [$ticket, $message->uuid])),
            'attachmentLimit' => TicketScreen::attachmentLimit(),
            'attachmentBytes' => TicketScreen::attachmentBytes(),
        ]);
    }

    /** Une réponse sur un ticket résolu le rouvre (ReplyToTicket) : le message le dit. */
    public function reply(ReplyTicketRequest $request, Ticket $ticket, ReplyToTicket $reply): RedirectResponse
    {
        $wasResolved = $ticket->status === TicketStatus::Resolved;

        try {
            $reply->handle($ticket, $request->user(), $request->validated('body'), $request->file('attachment'));
        } catch (ActionRefused $refused) {
            return to_route('app.tickets.show', $ticket)->withInput($request->only('body'))->with('error', $refused->getMessage());
        }

        $reopened = $wasResolved && $ticket->status === TicketStatus::InProgress;

        return to_route('app.tickets.show', $ticket)->with('success', __('portail.tickets.flash.'.($reopened ? 'reopened' : 'replied')));
    }

    public function close(Request $request, Ticket $ticket, CloseTicket $close): RedirectResponse
    {
        $close->handle($ticket, $request->user());

        return to_route('app.tickets.show', $ticket)->with('success', __('portail.tickets.flash.closed', ['reference' => $ticket->reference]));
    }

    /** Pièce jointe de l'ouverture. */
    public function attachment(Ticket $ticket): StreamedResponse
    {
        Gate::authorize('view', $ticket);

        return PrivateFile::download($ticket->attachment_path, (string) $ticket->attachment_name);
    }

    /** Pièce jointe d'un message visible : une note interne n'est jamais trouvée (404). */
    public function messageAttachment(Ticket $ticket, string $message): StreamedResponse
    {
        Gate::authorize('view', $ticket);
        $message = $ticket->visibleMessages()->where('uuid', $message)->firstOrFail();

        return PrivateFile::download($message->attachment_path, (string) $message->attachment_name);
    }
}
