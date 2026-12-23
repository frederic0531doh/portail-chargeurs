<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Ticket\CloseTicket;
use App\Actions\Ticket\OpenGuestTicket;
use App\Actions\Ticket\OpenTicket;
use App\Actions\Ticket\ReplyToTicket;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\Api\CheckActiveOrganization;
use App\Http\Requests\Api\V1\Ticket\ListTicketRequest;
use App\Http\Requests\Api\V1\Ticket\ReplyTicketRequest;
use App\Http\Requests\Api\V1\Ticket\StoreTicketRequest;
use App\Http\Resources\V1\GuestTicketResource;
use App\Http\Resources\V1\TicketDetailResource;
use App\Http\Resources\V1\TicketResource;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Files\PrivateFile;
use App\Support\Organization\ActiveOrganization;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Assistance : ouverture (invité ou chargeur), liste et fil d'un ticket, réponse et clôture par le demandeur.
 * `can:view,ticket` (routes/api.php) répond 404 hors de ses structures. Jamais de note interne.
 */
class TicketController extends Controller
{
    /** @return array<int|string, mixed> */
    public static function relations(): array
    {
        return ['organization', 'service'];
    }

    /** Tickets de la structure active. Filtres `filter[status]` (valeurs séparées par des virgules) et `filter[q]` (référence ou sujet). */
    public function index(ListTicketRequest $request): AnonymousResourceCollection
    {
        $query = $request->user()->currentOrganization()->tickets()->with(self::relations())
            ->withCount('visibleMessages')->withMax('visibleMessages', 'created_at');

        if ($statuses = $request->statuses()) {
            $query->whereIn('status', $statuses);
        }

        if (filled($q = $request->validated('filter.q'))) {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(fn ($search) => $search->where('reference', 'like', $like)->orWhere('subject', 'like', $like));
        }

        return TicketResource::collection($request->paginate($query));
    }

    /**
     * Ouvre un ticket (201). Sans jeton : invité, nom et e-mail obligatoires, réponse réduite. Avec un jeton de chargeur :
     * au nom de la structure active, pièce jointe facultative.
     *
     * @unauthenticated
     */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function store(StoreTicketRequest $request, OpenTicket $open, OpenGuestTicket $openGuest): JsonResponse
    {
        if ($request->bearerToken() === null) {
            $ticket = $openGuest->handle($request->validated(), $request->ip(), fromForm: false);

            return (new GuestTicketResource($ticket))->response()->setStatusCode(201);
        }

        $user = $this->shipper($request);
        $organization = ActiveOrganization::expect($user, $request->header(CheckActiveOrganization::HEADER));
        $ticket = $open->handle($user, $organization, $request->safe()->except('attachment'), $request->file('attachment'));

        return (new TicketDetailResource($this->load($ticket)))->response()->setStatusCode(201);
    }

    public function show(Ticket $ticket): TicketDetailResource
    {
        return new TicketDetailResource($this->load($ticket));
    }

    /** Réponse du demandeur (201) ; rouvre un ticket résolu. */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function reply(ReplyTicketRequest $request, Ticket $ticket, ReplyToTicket $reply): JsonResponse
    {
        $reply->handle($ticket, $request->user(), $request->validated('body'), $request->file('attachment'));

        return (new TicketDetailResource($this->load($ticket)))->response()->setStatusCode(201);
    }

    public function close(Request $request, Ticket $ticket, CloseTicket $close): TicketDetailResource
    {
        return new TicketDetailResource($this->load($close->handle($ticket, $request->user())));
    }

    /** Pièce jointe de l'ouverture. Adresse signée fournie par la ressource. */
    public function attachment(Ticket $ticket): StreamedResponse
    {
        return PrivateFile::download($ticket->attachment_path, (string) $ticket->attachment_name);
    }

    /** Pièce jointe d'un message visible (404 pour une note interne). */
    public function messageAttachment(Ticket $ticket, string $message): StreamedResponse
    {
        $message = $ticket->visibleMessages()->where('uuid', $message)->firstOrFail();

        return PrivateFile::download($message->attachment_path, (string) $message->attachment_name);
    }

    /** Jeton envoyé : il doit être valable, d'un chargeur à l'e-mail vérifié, membre d'une structure. */
    private function shipper(Request $request): User
    {
        $user = $request->user('sanctum');

        if (! $user instanceof User || ! $user->tokenCan('shipper')) {
            throw new AuthenticationException;
        }

        if (! $user->hasVerifiedEmail()) {
            throw new PortailException(403, 'auth.unverified', __('domain.email_unverified'));
        }

        if (! $user->currentOrganization()) {
            throw new PortailException(403, 'auth.organization_required', __('domain.organization_required'));
        }

        return $user;
    }

    private function load(Ticket $ticket): Ticket
    {
        return $ticket->fresh()->load([...self::relations(), 'visibleMessages' => fn ($messages) => $messages->with('user:id,name')->orderBy('id')])
            ->loadCount('visibleMessages')->loadMax('visibleMessages', 'created_at');
    }
}
