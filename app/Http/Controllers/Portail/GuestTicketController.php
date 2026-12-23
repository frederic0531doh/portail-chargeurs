<?php

namespace App\Http\Controllers\Portail;

use App\Actions\Ticket\CloseTicket;
use App\Actions\Ticket\OpenGuestTicket;
use App\Actions\Ticket\ReplyToTicket;
use App\Enums\TicketStatus;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\TicketScreen;
use App\Http\Middleware\LocalizePortail;
use App\Http\Requests\Portail\Ticket\StoreGuestTicketRequest;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Support\Files\PrivateFile;
use App\Support\Ticket\GuestTicketLink;
use App\Support\Ticket\TicketAbilities;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ticket sans compte : ouverture depuis /aide#ticket, puis suivi par le lien signé reçu par e-mail (GuestTicketLink,
 * route `help.tickets.show`). La signature tient lieu de droit : chaque adresse de la page (réponse, clôture, pièce
 * jointe, autre langue) est signée avec la même échéance que le lien reçu, qui n'est jamais prolongée ici. Lien
 * expiré ou altéré : page « lien expiré » (bootstrap/app.php). Un ticket de chargeur n'a pas de lien : 404.
 */
class GuestTicketController extends Controller
{
    public function store(StoreGuestTicketRequest $request, OpenGuestTicket $open): RedirectResponse
    {
        $back = route('help').'#ticket';
        $input = $request->only(['name', 'email', 'phone', 'service', 'subject', 'body']);

        try {
            $ticket = $open->handle($request->all(), $request->ip());
        } catch (ActionRefused $refused) {
            return redirect()->to($back)->withInput($input)->with('ticket_refused', [
                'code' => $refused->errorCode, 'message' => $refused->getMessage(),
            ]);
        }

        return redirect()->to($back)->with('ticket_sent', ['reference' => $ticket->reference, 'email' => $ticket->email]);
    }

    public function show(Request $request, Ticket $ticket): Response
    {
        $this->ensureGuest($ticket);
        $expires = $this->expiresAt($request);
        $sign = fn (string $route, array $parameters = []) => $this->signed($request, $route, $ticket, $expires, $parameters);

        view()->share('localeLinks', [
            'fr' => $this->signed($request, GuestTicketLink::ROUTE, $ticket, $expires, locale: 'fr'),
            'en' => $this->signed($request, GuestTicketLink::ROUTE, $ticket, $expires, locale: LocalizePortail::PREFIXED_LOCALE),
        ]);

        return response()->view('portail.help.ticket', [
            'ticket' => $ticket->load('service'),
            'can' => TicketAbilities::for(null, $ticket),
            'thread' => TicketScreen::thread($ticket, null,
                fn () => $sign('help.tickets.attachment'),
                fn (TicketMessage $message) => $sign('help.tickets.messages.attachment', ['message' => $message->uuid])),
            'replyUrl' => $sign('help.tickets.reply'),
            'closeUrl' => $sign('help.tickets.close'),
            'expires' => $expires,
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /** Réponse de l'invité, sans pièce jointe ; rouvre un ticket résolu. Erreur : retour sur la page, saisie gardée. */
    public function reply(Request $request, Ticket $ticket, ReplyToTicket $reply): RedirectResponse
    {
        $this->ensureGuest($ticket);
        $page = $this->signed($request, GuestTicketLink::ROUTE, $ticket, $this->expiresAt($request));
        $wasResolved = $ticket->status === TicketStatus::Resolved;

        try {
            // Mêmes règles que l'action, avec le nom du champ dans la langue de la page.
            Validator::make($request->only('body'), ReplyToTicket::messageRules(), [], ['body' => mb_strtolower(__('portail.tickets.create.body'))])->validate();
            $reply->asGuest($ticket, $request->input('body'));
        } catch (ValidationException $invalid) {
            return redirect()->to($page.'#repondre')->withErrors($invalid->errors())->withInput($request->only('body'));
        } catch (ActionRefused $refused) {
            return redirect()->to($page.'#repondre')->withInput($request->only('body'))->with('error', $refused->getMessage());
        }

        $reopened = $wasResolved && $ticket->status === TicketStatus::InProgress;

        return redirect()->to($page)->with('success', __('portail.help.ticket.flash.'.($reopened ? 'reopened' : 'replied')));
    }

    public function close(Request $request, Ticket $ticket, CloseTicket $close): RedirectResponse
    {
        $this->ensureGuest($ticket);
        $page = $this->signed($request, GuestTicketLink::ROUTE, $ticket, $this->expiresAt($request));

        try {
            $close->asGuest($ticket);
        } catch (InvalidTransition|ActionRefused $refused) {
            return redirect()->to($page)->with('error', $refused->getMessage());
        }

        return redirect()->to($page)->with('success', __('portail.help.ticket.flash.closed', ['reference' => $ticket->reference]));
    }

    /** Pièce jointe de l'ouverture (un invité n'en envoie pas, mais l'adresse reste cohérente avec l'espace chargeur). */
    public function attachment(Ticket $ticket): StreamedResponse
    {
        $this->ensureGuest($ticket);

        return PrivateFile::download($ticket->attachment_path, (string) $ticket->attachment_name);
    }

    /** Pièce jointe d'une réponse visible de l'assistance : une note interne n'est jamais trouvée (404). */
    public function messageAttachment(Ticket $ticket, string $message): StreamedResponse
    {
        $this->ensureGuest($ticket);
        $message = $ticket->visibleMessages()->where('uuid', $message)->firstOrFail();

        return PrivateFile::download($message->attachment_path, (string) $message->attachment_name);
    }

    private function ensureGuest(Ticket $ticket): void
    {
        abort_unless($ticket->isGuest(), 404);
    }

    /** Échéance du lien ouvert (paramètre `expires`, déjà vérifié par le middleware `signed`). */
    private function expiresAt(Request $request): CarbonInterface
    {
        $expires = $request->query('expires');

        return is_numeric($expires) ? CarbonImmutable::createFromTimestamp((int) $expires) : now()->addHour();
    }

    /**
     * Adresse signée de la page, sur l'hôte de la requête, dans la langue courante ou dans `$locale`.
     *
     * @param  array<string, string>  $parameters
     */
    private function signed(Request $request, string $route, Ticket $ticket, CarbonInterface $expires, array $parameters = [], ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $root = $request->attributes->get('portail.root', $request->root())
            .($locale === LocalizePortail::PREFIXED_LOCALE ? '/'.$locale : '');
        $url = new UrlGenerator(app('router')->getRoutes(), Request::create($root));
        $url->useOrigin($root);
        $url->setKeyResolver(fn () => config('app.key'));

        return $url->temporarySignedRoute($route, $expires, ['ticket' => $ticket->uuid, ...$parameters]);
    }
}
