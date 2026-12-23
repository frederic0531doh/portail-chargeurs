<?php

use App\Actions\Ticket\AddTicketNote;
use App\Actions\Ticket\AnswerTicket;
use App\Enums\StaffRole;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Notifications\Ticket\TicketRequesterMail;
use App\Support\PortailUrl;
use App\Support\Ticket\GuestTicketLink;
use App\Support\Ticket\TicketSpamGuard;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const GUEST_HELP = 'http://localhost/aide';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2027-01-10 09:00:00');
    $this->seed(CatalogSeeder::class);
    Storage::fake('private');
    Notification::fake();
    $this->agent = User::factory()->staff(StaffRole::Support)->create();
    $this->form = function (array $data = []): array {
        $token = TicketSpamGuard::formToken();
        $this->travel(5)->seconds();

        return ['name' => 'Koffi Yao', 'email' => 'koffi@example.ci', 'phone' => '', 'service' => 'dut', 'subject' => 'Tarif du DUT',
            'body' => 'Quel est le tarif ?', TicketSpamGuard::HONEYPOT => '', TicketSpamGuard::FORM_TOKEN => $token, ...$data];
    };
    $this->send = fn (array $data = [], string $ip = '196.47.1.1') => $this->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post(GUEST_HELP.'/tickets', ($this->form)($data));
    // Liens des e-mails : base APP_URL (PortailUrl), comme GuestTicketLink::url().
    config(['app.url' => 'http://localhost']);
    $this->link = fn (Ticket $ticket, string $route = GuestTicketLink::ROUTE, array $parameters = []) => PortailUrl::signedRoute($route, ['ticket' => $ticket->uuid, ...$parameters], 'fr', GuestTicketLink::expiresAt());
});

test('le formulaire de /aide a ses champs, son jeton, un champ piège caché et les coordonnées à côté', function () {
    $html = $this->get(GUEST_HELP.'?service=bsc')->assertOk()
        ->assertSeeInOrder(['id="ticket"', '02 — Écrire à l’assistance', 'Nom et prénoms', 'E-mail', 'Téléphone (facultatif)', 'Service concerné', 'Sujet', 'Message', 'Envoyer ma question', 'Vous préférez appeler', 'href="tel:+2252721259933"', 'Délai de réponse', '[à fournir]'], false)
        ->assertSee('<option value="bsc" selected>', false)->assertSee('name="form_token"', false)->getContent();

    expect($html)->toMatch('~<div class="hp-trap" aria-hidden="true">\s*<label for="f-website">[^<]+</label>\s*<input type="text" id="f-website" name="website" value="" tabindex="-1" autocomplete="off">~');
});

test('un invité envoie une question : ticket enregistré, référence et e-mail de suivi annoncés', function () {
    ($this->send)()->assertRedirect(GUEST_HELP.'#ticket');
    $ticket = Ticket::query()->sole();

    expect($ticket->isGuest())->toBeTrue()->and($ticket)->name->toBe('Koffi Yao')->email->toBe('koffi@example.ci')->service->slug->toBe('dut');
    $this->get(GUEST_HELP)->assertSee('Votre question est envoyée')
        ->assertSee("Référence de votre ticket\u{00A0}: TCK-2027-00001. Un e-mail de confirmation part vers koffi@example.ci")
        ->assertDontSee('name="website"', false);
    Notification::assertSentOnDemand(TicketRequesterMail::class, function (TicketRequesterMail $notification, array $channels, object $notifiable) use ($ticket) {
        $url = (string) $notification->toMail($notifiable)->actionUrl;

        return str_contains($url, '/aide/tickets/'.$ticket->uuid) && str_contains($url, 'signature=');
    });
});

test('une saisie incomplète rouvre le formulaire avec les erreurs reliées aux champs', function () {
    ($this->send)(['email' => 'pas-un-email', 'subject' => ''])->assertRedirect(GUEST_HELP.'#ticket');

    $this->get(GUEST_HELP)->assertSee('aria-invalid="true" aria-describedby="f-email-aide f-email-erreur"', false)->assertSee('Koffi Yao');
    expect(Ticket::query()->count())->toBe(0);
});

test('champ piège rempli, envoi trop rapide ou jeton expiré : refus expliqué, rien n’est écrit', function (string $case) {
    $data = match ($case) {
        'piège' => [TicketSpamGuard::HONEYPOT => 'http://spam.example'],
        'trop rapide' => (function () {
            config(['portail.tickets.guest_min_seconds' => 10]); // envoyé 5 secondes après l'affichage

            return [];
        })(),
        'altéré' => [TicketSpamGuard::FORM_TOKEN => 'faux'],
        'expiré' => (function () {
            $token = TicketSpamGuard::formToken();
            $this->travel(3)->hours();

            return [TicketSpamGuard::FORM_TOKEN => $token];
        })(),
    };

    ($this->send)($data)->assertRedirect(GUEST_HELP.'#ticket');

    $this->get(GUEST_HELP)->assertSee('Votre message n’est pas parti')
        ->assertSee('Rechargez la page, patientez quelques secondes, puis réessayez.')->assertSee('Tarif du DUT');
    expect(Ticket::query()->count())->toBe(0);
})->with(['piège', 'trop rapide', 'expiré', 'altéré']);

test('limite atteinte : le délai d’attente est annoncé', function () {
    foreach (range(1, 3) as $i) {
        ($this->send)(['subject' => "Question {$i}"])->assertRedirect();
    }

    ($this->send)(['subject' => 'Question de trop'])->assertRedirect(GUEST_HELP.'#ticket');
    $this->get(GUEST_HELP)->assertSee('Trop de messages envoyés')->assertSee('Réessayez dans')->assertSee('Question de trop');
    expect(Ticket::query()->count())->toBe(3);
});

test('un chargeur connecté est renvoyé vers son espace', function () {
    $this->actingAs(User::factory()->inOrganization()->create());

    $this->get(GUEST_HELP.'?service=dut')->assertOk()->assertSee('ouvrez votre ticket depuis votre espace')
        ->assertSee('href="http://localhost/espace/assistance/nouveau?service=dut"', false)->assertDontSee('name="form_token"', false);
});

test('la page signée montre le fil visible, jamais une note interne, avec les en-têtes de confidentialité', function () {
    $ticket = Ticket::factory()->create(['name' => 'Koffi Yao', 'subject' => 'Tarif du DUT', 'body' => 'Quel est le tarif ?']);
    app(AnswerTicket::class)->handle($ticket, $this->agent, 'Le tarif est sur la fiche.', uploadOf('grille.pdf'));
    app(AddTicketNote::class)->handle($ticket, $this->agent, 'Note secrète de l’agent.');
    Storage::disk('private')->put('tickets/note.pdf', PDF_BYTES);
    $note = TicketMessage::factory()->for($ticket)->create(['body' => 'Autre note']);
    $note->forceFill(['is_internal' => true, 'attachment_path' => 'tickets/note.pdf', 'attachment_name' => 'note-interne.pdf'])->save();

    expect(GuestTicketLink::url($ticket))->toBe(($this->link)($ticket));
    $response = $this->get(($this->link)($ticket))->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Referrer-Policy', 'same-origin')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertSeeInOrder(['Suivi du ticket '.$ticket->reference, 'Tarif du DUT', 'En cours', 'Koffi Yao', 'Quel est le tarif ?', 'Assistance OIC', 'Le tarif est sur la fiche.', 'grille.pdf', 'Répondre', 'Clôturer le ticket'])
        ->assertDontSee('Note secrète')->assertDontSee('Autre note')->assertDontSee('note-interne.pdf');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    $answer = $ticket->visibleMessages()->sole();
    $this->get(($this->link)($ticket, 'help.tickets.messages.attachment', ['message' => $answer->uuid]))->assertOk()->assertDownload('grille.pdf');
    $this->get(($this->link)($ticket, 'help.tickets.messages.attachment', ['message' => $note->uuid]))->assertNotFound();

    // Changer de langue garde un lien signé valable.
    preg_match('~href="(http://localhost/en/aide/tickets/[^"]+)"~', $response->getContent(), $english);
    $this->get(html_entity_decode($english[1]))->assertOk()->assertSee('Ticket '.$ticket->reference)->assertSee('OIC support');
});

test('l’invité répond (le ticket résolu est rouvert) puis clôt son ticket', function () {
    $ticket = Ticket::factory()->status(TicketStatus::Resolved)->create();
    $page = ($this->link)($ticket);
    $html = $this->get($page)->assertSee('votre réponse le rouvre')->getContent();
    preg_match('~action="([^"]+/reponse[^"]*)"~', $html, $reply);
    preg_match('~action="([^"]+/cloture[^"]*)"~', $html, $close);

    $this->post(html_entity_decode($reply[1]), ['body' => ''])->assertRedirect();
    expect($ticket->visibleMessages()->count())->toBe(0);

    $response = $this->post(html_entity_decode($reply[1]), ['body' => 'Ce n’est pas réglé.']);
    $response->assertSessionHas('success', "Votre réponse est envoyée\u{00A0}: le ticket est rouvert. L’assistance de l’OIC vous répondra par e-mail.");
    expect($ticket->fresh()->status)->toBe(TicketStatus::InProgress)
        ->and($ticket->visibleMessages()->sole())->from_requester->toBeTrue()->user_id->toBeNull();
    $this->get($response->headers->get('Location'))->assertOk()->assertSee('Ce n’est pas réglé.');

    $this->post(html_entity_decode($close[1]))->assertSessionHas('success', 'Le ticket '.$ticket->reference.' est clôturé. Merci.');
    expect($ticket->fresh()->status)->toBe(TicketStatus::Closed);
    $this->get($page)->assertOk()->assertSee('il reste consultable')->assertDontSee('Votre réponse')->assertDontSee('Clôturer le ticket');
    $this->post(html_entity_decode($reply[1]), ['body' => 'Encore'])->assertSessionHas('error', 'Ce ticket est clôturé : ouvrez un nouveau ticket.');
});

test('lien altéré ou expiré : page « lien expiré » sans accès au ticket', function () {
    $ticket = Ticket::factory()->create(['subject' => 'Sujet confidentiel']);
    $page = ($this->link)($ticket);

    $this->get($page.'x')->assertForbidden()->assertSee('Ce lien n’est plus valable')->assertSee('valable 30 jours')
        ->assertSee(GUEST_HELP.'#ticket', false)->assertDontSee('Sujet confidentiel')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get('http://localhost/aide/tickets/'.$ticket->uuid)->assertForbidden();
    $this->post(str_replace('/aide/tickets/'.$ticket->uuid, '/aide/tickets/'.$ticket->uuid.'/cloture', $page))->assertForbidden();

    $this->travel(31)->days();
    $this->get($page)->assertForbidden()->assertSee('Ce lien n’est plus valable');
    expect($ticket->fresh()->status)->toBe(TicketStatus::Received);
});

test('le ticket d’un chargeur n’a pas de page invité', function () {
    $user = User::factory()->inOrganization()->create();
    $ticket = Ticket::factory()->openedBy($user, $user->organizations->first())->create();

    $this->get(($this->link)($ticket))->assertNotFound();
    $this->post(($this->link)($ticket, 'help.tickets.close'))->assertNotFound();
    expect($ticket->fresh()->status)->toBe(TicketStatus::Received);
});
