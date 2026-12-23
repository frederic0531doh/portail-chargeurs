<?php

use App\Actions\Ticket\AddTicketNote;
use App\Actions\Ticket\AnswerTicket;
use App\Actions\Ticket\ResolveTicket;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\TicketStatus;
use App\Models\Organization;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Société Démo SA']);
    $this->owner = User::factory()->inOrganization($this->organization)->create(['name' => 'Aminata Koné']);
    $this->agent = User::factory()->staff(StaffRole::Support)->create(['name' => 'Agent Nommé']);
    $this->key = fn () => ['Idempotency-Key' => (string) Str::uuid()];
    $this->withHeader('Accept-Language', 'fr');
    Service::factory()->create(['slug' => 'bsc', 'is_published' => true, 'title_fr' => 'BSC en ligne']);
});

test('invité sans jeton : nom et e-mail obligatoires, réponse réduite, clé obligatoire et rejouée', function () {
    $body = ['name' => 'Koffi Yao', 'email' => 'koffi@example.ci', 'subject' => 'Tarif', 'body' => 'Quel tarif ?', 'service' => 'bsc'];

    $this->postJson('/api/v1/tickets', $body)->assertStatus(400)->assertJsonPath('code', 'idempotency.key_required');
    $this->postJson('/api/v1/tickets', ['subject' => 'x'], ($this->key)())->assertUnprocessable()
        ->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors(['name', 'email', 'body']);

    $key = ($this->key)();
    $first = $this->postJson('/api/v1/tickets', $body, $key)->assertCreated()
        ->assertJsonPath('data.reference', 'TCK-2027-00001')->assertJsonPath('data.status', 'received')
        ->assertJsonPath('data.status_label', 'Reçu')
        ->assertJsonMissingPath('data.email')->assertJsonMissingPath('data.body')->assertJsonMissingPath('data.id');
    $this->postJson('/api/v1/tickets', $body, $key)->assertCreated()->assertHeader('Idempotency-Replayed', 'true')
        ->assertJsonPath('data.uuid', $first->json('data.uuid'));

    expect(Ticket::query()->sole())->isGuest()->toBeTrue()->service_id->not->toBeNull();
});

test('invité : limite d’envois par e-mail (429 avec retry_after)', function () {
    $body = ['name' => 'Koffi', 'email' => 'koffi@example.ci', 'subject' => 'S', 'body' => 'B'];

    foreach (range(1, 3) as $i) {
        $this->postJson('/api/v1/tickets', $body, ($this->key)())->assertCreated();
    }

    $this->postJson('/api/v1/tickets', $body, ($this->key)())->assertStatus(429)->assertJsonPath('code', 'ticket.too_many')->assertHeader('Retry-After');
});

test('chargeur : ticket au nom de la structure active, pièce jointe, réponse complète ; jeton invalide 401', function () {
    $this->withToken('jeton-invalide')->postJson('/api/v1/tickets', ['subject' => 'S', 'body' => 'B'], ($this->key)())
        ->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');

    asShipper($this->owner);
    $response = $this->post('/api/v1/tickets', [
        'subject' => 'Accès au BSC', 'body' => 'Je ne vois pas mon dossier.', 'service' => 'bsc', 'name' => 'Ignoré',
        'attachment' => uploadOf('releve.pdf'),
    ], [...($this->key)(), 'Accept' => 'application/json'])->assertCreated()
        ->assertJsonPath('data.organization.legal_name', 'Société Démo SA')
        ->assertJsonPath('data.service', ['slug' => 'bsc', 'title' => 'BSC en ligne'])
        ->assertJsonPath('data.requester', ['name' => 'Aminata Koné', 'is_me' => true])
        ->assertJsonPath('data.is_assigned', false)
        ->assertJsonPath('data.attachment.name', 'releve.pdf')
        ->assertJsonPath('data.attachment.mime_type', 'application/pdf')
        ->assertJsonPath('data.messages', [])
        ->assertJsonPath('data.actions', ['can_reply' => true, 'can_close' => true]);

    $this->get($response->json('data.attachment.download_url'))->assertOk()->assertDownload('releve.pdf');

    $unverified = User::factory()->unverified()->inOrganization($this->organization)->create();
    asShipper($unverified);
    $this->postJson('/api/v1/tickets', ['subject' => 'S', 'body' => 'B'], ($this->key)())->assertForbidden()->assertJsonPath('code', 'auth.unverified');
});

test('liste et détail : jamais de note interne ; nom de l’agent non communiqué ; 404 pour une autre structure', function () {
    $ticket = Ticket::factory()->openedBy($this->owner, $this->organization)->create(['subject' => 'Accès au BSC']);
    app(AddTicketNote::class)->handle($ticket, $this->agent, 'Note confidentielle de l’agent');
    app(AnswerTicket::class)->handle($ticket, $this->agent, 'Réponse visible', uploadOf('guide.pdf'));
    Ticket::factory()->openedBy($this->owner, $this->organization)->status(TicketStatus::Closed)->create(['updated_at' => now()->subDay()]);
    $other = Organization::factory()->verified()->create();
    $foreign = Ticket::factory()->openedBy(User::factory()->inOrganization($other)->create(), $other)->create();

    asShipper(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());

    $this->getJson('/api/v1/tickets')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.uuid', $ticket->uuid)
        ->assertJsonPath('data.0.messages_count', 1)
        ->assertJsonPath('data.0.status', 'in_progress')
        ->assertJsonPath('data.0.is_assigned', true)
        ->assertJsonPath('data.0.requester.is_me', false)
        ->assertJsonMissingPath('data.0.messages');
    $this->getJson('/api/v1/tickets?filter[status]=closed')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/tickets?filter[q]=accès')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/tickets?filter[status]=nope')->assertUnprocessable();

    $show = $this->getJson('/api/v1/tickets/'.$ticket->uuid)->assertOk()
        ->assertJsonCount(1, 'data.messages')
        ->assertJsonPath('data.messages.0.body', 'Réponse visible')
        ->assertJsonPath('data.messages.0.from_requester', false)
        ->assertJsonPath('data.messages.0.author.name', 'Assistance OIC')
        ->assertJsonMissingPath('data.messages.0.is_internal');
    expect($show->getContent())->not->toContain('confidentielle')->not->toContain('Agent Nommé');
    $this->get($show->json('data.messages.0.attachment.download_url'))->assertOk();

    $note = $ticket->messages()->where('is_internal', true)->sole();
    $this->get(url()->temporarySignedRoute('api.v1.tickets.messages.attachment', now()->addMinutes(5), ['ticket' => $ticket->uuid, 'message' => $note->uuid]))->assertNotFound();

    $this->getJson('/api/v1/tickets/'.$foreign->uuid)->assertNotFound();
    $this->postJson('/api/v1/tickets/'.$foreign->uuid.'/messages', ['body' => 'x'], ($this->key)())->assertNotFound();
    $this->postJson('/api/v1/tickets/'.$foreign->uuid.'/close')->assertNotFound();
});

test('réponse : clé obligatoire, rouvre un ticket résolu, rejouée sans doublon ; clôture puis 409', function () {
    $ticket = Ticket::factory()->openedBy($this->owner, $this->organization)->create();
    app(ResolveTicket::class)->handle($ticket, $this->agent);
    asShipper($this->owner);
    $url = '/api/v1/tickets/'.$ticket->uuid.'/messages';

    $this->postJson($url, ['body' => 'Encore un souci'])->assertStatus(400);
    $this->postJson($url, ['body' => ''], ($this->key)())->assertUnprocessable()->assertJsonValidationErrors(['body']);

    $key = ($this->key)();
    $this->postJson($url, ['body' => 'Encore un souci'], $key)->assertCreated()
        ->assertJsonPath('data.status', 'in_progress')
        ->assertJsonPath('data.messages.0.from_requester', true)
        ->assertJsonPath('data.messages.0.author.name', 'Aminata Koné');
    $this->postJson($url, ['body' => 'Encore un souci'], $key)->assertCreated()->assertHeader('Idempotency-Replayed', 'true');
    expect($ticket->visibleMessages()->count())->toBe(1);

    $this->postJson('/api/v1/tickets/'.$ticket->uuid.'/close')->assertOk()->assertJsonPath('data.status', 'closed')
        ->assertJsonPath('data.actions', ['can_reply' => false, 'can_close' => false]);
    $this->postJson('/api/v1/tickets/'.$ticket->uuid.'/close')->assertConflict()->assertJsonPath('code', 'ticket.invalid_transition');
    $this->postJson($url, ['body' => 'Après'], ($this->key)())->assertConflict()->assertJsonPath('code', 'ticket.closed');
});

test('les points d’accès du suivi refusent un appel sans jeton', function (string $method, string $path) {
    $this->json($method, '/api/v1'.$path)->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
})->with([
    ['GET', '/tickets'],
    ['GET', '/tickets/0190a6f1-0000-7000-8000-000000000000'],
    ['POST', '/tickets/0190a6f1-0000-7000-8000-000000000000/messages'],
    ['POST', '/tickets/0190a6f1-0000-7000-8000-000000000000/close'],
]);
