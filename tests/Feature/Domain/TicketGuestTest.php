<?php

use App\Actions\Ticket\AddTicketNote;
use App\Actions\Ticket\AnswerTicket;
use App\Actions\Ticket\CloseTicket;
use App\Actions\Ticket\OpenGuestTicket;
use App\Actions\Ticket\ReplyToTicket;
use App\Actions\Ticket\ResolveTicket;
use App\Enums\StaffRole;
use App\Enums\TicketStatus;
use App\Exceptions\ActionRefused;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Ticket\TicketRequesterMail;
use App\Notifications\Ticket\TicketToHandle;
use App\Support\Ticket\GuestTicketLink;
use App\Support\Ticket\TicketSpamGuard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/** Ticket invité : protection contre les envois abusifs, lien signé de suivi, invisibilité des notes internes. */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00:00');
    Notification::fake();
    $this->agent = User::factory()->staff(StaffRole::Support)->create();

    // Page de suivi de portail-web : seule la signature compte ici.
    Route::get('/aide/tickets/{ticket}', fn (string $ticket) => 'fil '.$ticket)->middleware('signed')->name(GuestTicketLink::ROUTE);
    app('router')->getRoutes()->refreshNameLookups();

    $this->form = function (array $data = []): array {
        $token = TicketSpamGuard::formToken();
        $this->travel(5)->seconds();

        return ['name' => 'Koffi Yao', 'email' => 'koffi@example.ci', 'subject' => 'Tarif du BSC', 'body' => 'Quel est le tarif ?',
            TicketSpamGuard::HONEYPOT => '', TicketSpamGuard::FORM_TOKEN => $token, ...$data];
    };
    $this->guest = fn (array $data = [], string $ip = '196.47.1.1') => app(OpenGuestTicket::class)->handle(($this->form)($data), $ip);
    $this->code = function (Closure $run): string {
        try {
            $run();
        } catch (ActionRefused $e) {
            return $e->errorCode.':'.$e->getStatusCode();
        }

        return 'aucune erreur';
    };
});

test('ticket invité : enregistré, agents prévenus, e-mail avec lien signé ; journal sans nom, e-mail ni téléphone', function () {
    $ticket = ($this->guest)(['phone' => '+225 07 07 07 07']);

    expect($ticket->isGuest())->toBeTrue()
        ->and($ticket->reference)->toBe('TCK-2027-00001')
        ->and($ticket)->name->toBe('Koffi Yao')->phone->toBe('+225 07 07 07 07')->locale->toBe('fr');

    $log = ActivityLog::query()->where('action', 'ticket.opened')->sole();
    expect($log->changes)->toBe(['guest' => true, 'service' => null, 'attachment' => false])->and($log->user_id)->toBeNull()
        ->and(ActivityLog::query()->get()->toJson())->not->toContain('Koffi')->not->toContain('koffi@')->not->toContain('07 07')->not->toContain('tarif');

    Notification::assertSentTo($this->agent, TicketToHandle::class);
    Notification::assertSentOnDemand(TicketRequesterMail::class, function (TicketRequesterMail $n, array $channels, object $notifiable) use ($ticket) {
        $mail = $n->toMail($notifiable);

        return $notifiable->routes['mail'] === 'koffi@example.ci' && $n->change === 'opened'
            && str_contains((string) $mail->actionUrl, '/aide/tickets/'.$ticket->uuid) && str_contains((string) $mail->actionUrl, 'signature=');
    });
});

test('champ piège, envoi trop rapide, formulaire trop ancien ou jeton altéré : refus 422, rien n’est écrit', function () {
    expect(($this->code)(fn () => ($this->guest)([TicketSpamGuard::HONEYPOT => 'http://spam.example'])))->toBe('ticket.rejected:422')
        ->and(($this->code)(fn () => ($this->guest)([TicketSpamGuard::FORM_TOKEN => 'faux'])))->toBe('ticket.rejected:422')
        ->and(($this->code)(fn () => ($this->guest)([TicketSpamGuard::FORM_TOKEN => null])))->toBe('ticket.rejected:422');

    $tooFast = ['name' => 'A', 'email' => 'a@example.ci', 'subject' => 'S', 'body' => 'B', TicketSpamGuard::FORM_TOKEN => TicketSpamGuard::formToken()];
    expect(($this->code)(fn () => app(OpenGuestTicket::class)->handle($tooFast, '196.47.1.1')))->toBe('ticket.rejected:422');

    $this->travel(121)->minutes();
    expect(($this->code)(fn () => app(OpenGuestTicket::class)->handle($tooFast, '196.47.1.1')))->toBe('ticket.rejected:422')
        ->and(Ticket::query()->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(0);
    Notification::assertNothingSent();

    // Champs obligatoires : erreurs de validation avant toute autre vérification.
    expect(fn () => app(OpenGuestTicket::class)->handle(['email' => 'pas-un-email'], '196.47.1.1'))->toThrow(ValidationException::class);
});

test('limites : 5 tickets par adresse IP et par heure, 3 par e-mail et par jour', function () {
    foreach (range(1, 5) as $i) {
        ($this->guest)(['email' => "invite{$i}@example.ci"]);
    }

    expect(($this->code)(fn () => ($this->guest)(['email' => 'invite6@example.ci'])))->toBe('ticket.too_many:429');

    $this->travel(61)->minutes();
    ($this->guest)(['email' => 'invite6@example.ci']);

    foreach (['10.0.0.1', '10.0.0.2'] as $ip) {
        ($this->guest)(['email' => 'MEME@example.ci'], $ip);
    }
    ($this->guest)(['email' => 'meme@example.ci'], '10.0.0.3');

    expect(($this->code)(fn () => ($this->guest)(['email' => 'meme@example.ci'], '10.0.0.4')))->toBe('ticket.too_many:429')
        ->and(Ticket::query()->count())->toBe(9);

    // L'application mobile n'a ni piège ni jeton de formulaire : les limites s'appliquent quand même.
    $mobile = ['name' => 'A', 'email' => 'meme@example.ci', 'subject' => 'S', 'body' => 'B'];
    expect(($this->code)(fn () => app(OpenGuestTicket::class)->handle($mobile, '10.0.0.9', fromForm: false)))->toBe('ticket.too_many:429');
    app(OpenGuestTicket::class)->handle([...$mobile, 'email' => 'autre@example.ci'], '10.0.0.9', fromForm: false);
});

test('lien signé : valable 30 jours, refusé une fois expiré ou altéré', function () {
    $ticket = ($this->guest)();
    $url = GuestTicketLink::url($ticket);

    $this->get($url)->assertOk()->assertSee('fil '.$ticket->uuid);
    $this->get($url.'x')->assertForbidden();

    $this->travel(29)->days();
    $this->get($url)->assertOk();

    $this->travel(2)->days();
    $this->get($url)->assertForbidden();

    // Un nouvel e-mail porte un nouveau lien, valable à nouveau 30 jours.
    $this->get(GuestTicketLink::url($ticket))->assertOk();

    $chargeur = User::factory()->inOrganization()->create();
    $own = Ticket::factory()->openedBy($chargeur, $chargeur->organizations->first())->create();
    expect(GuestTicketLink::url($own))->toBeNull();
});

test('fil de l’invité : réponses visibles seulement, e-mail sans note interne, réponse qui rouvre, clôture', function () {
    $ticket = ($this->guest)();
    Notification::fake();

    app(AddTicketNote::class)->handle($ticket, $this->agent, 'Note : invité déjà venu au guichet.');
    app(AnswerTicket::class)->handle($ticket, $this->agent, 'Le tarif est [à fournir].');

    expect($ticket->visibleMessages()->pluck('body')->all())->toBe(['Le tarif est [à fournir].']);
    Notification::assertSentOnDemandTimes(TicketRequesterMail::class, 1);
    Notification::assertSentOnDemand(TicketRequesterMail::class, function (TicketRequesterMail $n, array $channels, object $notifiable) {
        $text = json_encode($n->toMail($notifiable)->toArray());

        return $channels === ['mail'] && $n->change === 'answered' && str_contains($text, 'Le tarif est') && ! str_contains($text, 'guichet');
    });

    app(ResolveTicket::class)->handle($ticket, $this->agent);
    app(ReplyToTicket::class)->asGuest($ticket, 'Merci, et pour le DUT ?');
    expect($ticket->fresh()->status)->toBe(TicketStatus::InProgress)
        ->and($ticket->visibleMessages()->latest('id')->first())->from_requester->toBeTrue()->user_id->toBeNull();

    config(['portail.tickets.guest_replies_per_hour' => 1]);
    expect(($this->code)(fn () => app(ReplyToTicket::class)->asGuest($ticket, 'Encore')))->toBe('ticket.too_many:429');

    app(CloseTicket::class)->asGuest($ticket);
    expect($ticket->fresh()->status)->toBe(TicketStatus::Closed);

    // Le lien d'un invité ne donne aucun droit sur le ticket d'un chargeur.
    $organization = Organization::factory()->verified()->create();
    $chargeur = User::factory()->inOrganization($organization)->create();
    $own = Ticket::factory()->openedBy($chargeur, $organization)->create();
    expect(fn () => app(ReplyToTicket::class)->asGuest($own, 'x'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CloseTicket::class)->asGuest($own))->toThrow(AuthorizationException::class);
});
