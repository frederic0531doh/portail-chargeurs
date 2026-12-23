<?php

use App\Enums\StaffRole;
use App\Enums\TicketStatus;
use App\Events\TicketChanged;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Notifications\Ticket\TicketToHandle;
use App\Notifications\Ticket\TicketUpdated;
use App\Support\Admin\AdminModule;
use App\Support\Admin\QueueCounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Ivoire Négoce']);
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->agent = confirmedAgent(StaffRole::Support);
    $this->ticket = Ticket::factory()->openedBy($this->owner, $this->organization)->create(['subject' => 'Paiement bloqué', 'created_at' => now()->subDays(2)]);
});

function adminTicketLogged(string $action, Ticket $ticket, User $by): bool
{
    return ActivityLog::query()->where('action', $action)->where('user_id', $by->id)->whereMorphedTo('subject', $ticket)->exists();
}

test('la file sépare les tickets par onglet, avec compteurs, filtres et recherche', function () {
    $colleague = confirmedAgent(StaffRole::Support);
    Ticket::factory()->status(TicketStatus::InProgress)->create(['subject' => 'Carte en retard', 'assigned_to' => $this->agent->id]);
    Ticket::factory()->status(TicketStatus::InProgress)->create(['subject' => 'Question BSC', 'assigned_to' => $colleague->id, 'email' => 'invite@exemple.ci']);
    Ticket::factory()->status(TicketStatus::Resolved)->create(['subject' => 'Résolu hier']);
    Ticket::factory()->status(TicketStatus::Closed)->create(['subject' => 'Ancien clos']);
    $this->actingAs($this->agent);

    $response = $this->get(route('admin.tickets.index'))->assertOk()
        ->assertSee($this->ticket->reference)->assertSee('Paiement bloqué')->assertSee('Ivoire Négoce')->assertDontSee('Carte en retard');
    foreach (['Reçus' => 1, 'En cours' => 2, 'Mes tickets' => 1, 'Résolus' => 1, 'Clôturés' => 1] as $tab => $count) {
        $response->assertSeeHtml($tab.' <span class="badge badge-sm tabular-nums">'.$count.'</span>');
    }

    $this->get(route('admin.tickets.index', ['statut' => 'mes-tickets']))->assertSee('Carte en retard')->assertDontSee('Question BSC');
    $this->get(route('admin.tickets.index', ['statut' => 'en-cours', 'agent' => $colleague->uuid]))->assertSee('Question BSC')->assertDontSee('Carte en retard');
    $this->get(route('admin.tickets.index', ['statut' => 'en-cours', 'q' => 'invite@exemple']))->assertSee('Question BSC')->assertDontSee('Carte en retard');
    $this->get(route('admin.tickets.index', ['statut' => 'clotures']))->assertSee('Ancien clos');
    $this->get(route('admin.tickets.index'))->assertSee('[à fournir] par l’OIC');
});

test('prendre en charge : le ticket est confié à l’agent, passe en cours, journalisé et le demandeur prévenu', function () {
    $this->actingAs($this->agent)->post(route('admin.tickets.take', $this->ticket))
        ->assertRedirect(route('admin.tickets.show', $this->ticket))->assertSessionHas('success');

    expect($this->ticket->fresh())->status->toBe(TicketStatus::InProgress)->assigned_to->toBe($this->agent->id)
        ->and(adminTicketLogged('ticket.taken', $this->ticket, $this->agent))->toBeTrue();
    Notification::assertSentTo($this->owner, TicketUpdated::class, fn (TicketUpdated $n) => $n->change === TicketChanged::IN_PROGRESS);
});

test('assigner : l’agent choisi est prévenu ; un agent non admissible est refusé en flash', function () {
    $colleague = confirmedAgent(StaffRole::Support);
    $bscOfficer = confirmedAgent(StaffRole::BscOfficer);
    $this->actingAs($this->agent);

    $this->get(route('admin.tickets.show', $this->ticket))->assertSee($colleague->name)->assertDontSee($bscOfficer->name);

    $this->post(route('admin.tickets.assign', $this->ticket), ['agent' => $bscOfficer->uuid])
        ->assertRedirect(route('admin.tickets.show', $this->ticket))->assertSessionHas('error', __('domain.ticket_invalid_assignee'));
    expect($this->ticket->fresh()->assigned_to)->toBeNull();

    $this->post(route('admin.tickets.assign', $this->ticket), ['_action' => 'assign'])->assertSessionHasErrors('agent');

    $this->post(route('admin.tickets.assign', $this->ticket), ['agent' => $colleague->uuid])->assertSessionHas('success');
    expect($this->ticket->fresh())->assigned_to->toBe($colleague->id)->status->toBe(TicketStatus::InProgress)
        ->and(adminTicketLogged('ticket.assigned', $this->ticket, $this->agent))->toBeTrue();
    Notification::assertSentTo($colleague, TicketToHandle::class, fn (TicketToHandle $n) => $n->change === TicketChanged::ASSIGNED);
});

test('répondre avec une pièce jointe : message visible, demandeur prévenu avec le texte, pièce téléchargeable', function () {
    $this->actingAs($this->agent)->post(route('admin.tickets.answer', $this->ticket), [
        'body' => 'Votre paiement est confirmé.',
        'attachment' => UploadedFile::fake()->createWithContent('recu.pdf', PDF_BYTES),
    ])->assertRedirect(route('admin.tickets.show', $this->ticket))->assertSessionHas('success');

    $message = TicketMessage::query()->sole();
    expect($message)->is_internal->toBeFalse()->from_requester->toBeFalse()->attachment_name->toBe('recu.pdf')
        ->and($this->ticket->fresh())->status->toBe(TicketStatus::InProgress)->assigned_to->toBe($this->agent->id)
        ->and(adminTicketLogged('ticket.replied', $this->ticket, $this->agent))->toBeTrue();
    Notification::assertSentTo($this->owner, TicketUpdated::class, fn (TicketUpdated $n) => $n->change === TicketChanged::ANSWERED && $n->answer === 'Votre paiement est confirmé.');

    $this->get(route('admin.tickets.show', $this->ticket))->assertSee('Votre paiement est confirmé.')->assertSee('recu.pdf');
    $this->get(route('admin.tickets.messages.attachment', [$this->ticket, $message->uuid]))->assertOk()->assertDownload('recu.pdf');
});

test('réponse vide ou trop longue refusée ; ticket clôturé : refus en flash', function () {
    $this->actingAs($this->agent);

    $this->post(route('admin.tickets.answer', $this->ticket), ['_action' => 'reponse', 'body' => ' '])->assertSessionHasErrors('body');
    $this->post(route('admin.tickets.answer', $this->ticket), ['body' => str_repeat('a', 5001)])->assertSessionHasErrors('body');
    $this->post(route('admin.tickets.note', $this->ticket), ['body' => ''])->assertSessionHasErrors('body');
    expect(TicketMessage::query()->count())->toBe(0);

    $closed = Ticket::factory()->openedBy($this->owner, $this->organization)->status(TicketStatus::Closed)->create();
    $this->post(route('admin.tickets.answer', $closed), ['body' => 'Trop tard'])->assertSessionHas('error', __('domain.ticket_closed'));
    $this->post(route('admin.tickets.take', $closed))->assertSessionHas('error', __('domain.ticket_closed'));
    expect(TicketMessage::query()->count())->toBe(0);
});

test('note interne : visible dans l’administration, jamais envoyée au demandeur', function () {
    $this->actingAs($this->agent)->post(route('admin.tickets.note', $this->ticket), ['body' => 'Client connu, vérifier le virement.'])
        ->assertSessionHas('success');

    expect(TicketMessage::query()->sole()->is_internal)->toBeTrue()
        ->and($this->ticket->fresh()->status)->toBe(TicketStatus::Received)
        ->and($this->ticket->visibleMessages()->count())->toBe(0)
        ->and(adminTicketLogged('ticket.note_added', $this->ticket, $this->agent))->toBeTrue();
    Notification::assertNothingSent();

    $this->get(route('admin.tickets.show', $this->ticket))->assertSee('Client connu, vérifier le virement.')->assertSee('Note interne, non visible du demandeur');
});

test('marquer résolu, puis une seconde fois : refus de transition en flash', function () {
    $this->actingAs($this->agent)->post(route('admin.tickets.resolve', $this->ticket))->assertSessionHas('success');

    expect($this->ticket->fresh())->status->toBe(TicketStatus::Resolved)->resolved_at->not->toBeNull()
        ->and(adminTicketLogged('ticket.resolved', $this->ticket, $this->agent))->toBeTrue();
    Notification::assertSentTo($this->owner, TicketUpdated::class, fn (TicketUpdated $n) => $n->change === TicketChanged::RESOLVED);

    $this->post(route('admin.tickets.resolve', $this->ticket))->assertSessionHas('error', fn (string $message) => str_contains($message, 'Résolu'));
});

test('fiche : demandeur invité, pièce jointe de l’ouverture et ancienneté', function () {
    $path = 'tickets/'.Str::uuid().'.pdf';
    Storage::disk('private')->put($path, PDF_BYTES);
    $guest = Ticket::factory()->create(['name' => 'Awa Koné', 'subject' => 'Question', 'attachment_path' => $path, 'attachment_name' => 'piece.pdf', 'attachment_mime' => 'application/pdf', 'attachment_size' => strlen(PDF_BYTES)]);
    $this->actingAs($this->agent);

    $this->get(route('admin.tickets.show', $guest))->assertOk()->assertSee('Awa Koné')->assertSee('Invité, sans compte')->assertSee('piece.pdf')->assertSee('Prendre en charge');
    $this->get(route('admin.tickets.attachment', $guest))->assertOk()->assertDownload('piece.pdf');
});

test('menu, tableau de bord et « Mes dossiers assignés » comptent les tickets ouverts', function () {
    Ticket::factory()->status(TicketStatus::InProgress)->create(['assigned_to' => $this->agent->id, 'subject' => 'Le mien']);
    Ticket::factory()->status(TicketStatus::Resolved)->create();
    cache()->forget(QueueCounts::CACHE_KEY);
    $this->actingAs($this->agent);

    expect(app(QueueCounts::class)->for(AdminModule::Tickets))->toBe(2);
    $this->get(route('admin.dashboard'))->assertOk()->assertSee('Tickets ouverts')->assertSee(route('admin.tickets.index'))
        ->assertSee(route('admin.tickets.show', Ticket::query()->where('subject', 'Le mien')->sole()));
});

test('le lien de l’e-mail TicketToHandle mène à la fiche du ticket', function () {
    $mail = (new TicketToHandle($this->ticket, TicketChanged::OPENED))->toMail($this->agent);

    expect($mail->actionUrl)->toBe(url('admin/tickets/'.$this->ticket->uuid))
        ->and($mail->actionUrl)->toBe(route('admin.tickets.show', $this->ticket));
    $this->actingAs($this->agent)->get($mail->actionUrl)->assertOk()->assertSee($this->ticket->reference);
});

test('rôles : finance, éditeur et instructeur BSC reçoivent 403 ; un invité est redirigé', function () {
    foreach ([StaffRole::Finance, StaffRole::Editor, StaffRole::BscOfficer] as $role) {
        $this->actingAs(confirmedAgent($role));
        $this->get(route('admin.tickets.index'))->assertForbidden();
        $this->get(route('admin.tickets.show', $this->ticket))->assertForbidden();
        $this->post(route('admin.tickets.take', $this->ticket))->assertForbidden();
    }

    auth()->logout();
    $this->get(route('admin.tickets.index'))->assertRedirect(route('admin.login'));
    $this->actingAs(confirmedAgent(StaffRole::SuperAdmin))->get(route('admin.tickets.show', $this->ticket))->assertOk();
});
