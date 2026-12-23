<?php

use App\Actions\Ticket\AddTicketNote;
use App\Actions\Ticket\AnswerTicket;
use App\Actions\Ticket\AssignTicket;
use App\Actions\Ticket\CloseTicket;
use App\Actions\Ticket\OpenTicket;
use App\Actions\Ticket\ReplyToTicket;
use App\Actions\Ticket\ResolveTicket;
use App\Actions\Ticket\TakeTicket;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\TicketStatus;
use App\Enums\VerificationStatus;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Ticket\TicketRequesterMail;
use App\Notifications\Ticket\TicketToHandle;
use App\Notifications\Ticket\TicketUpdated;
use App\Services\Push\PushChannel;
use App\Support\Ticket\TicketAbilities;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Assistance : ouverture par un chargeur, messages, notes internes, prise en charge, statuts, fermeture automatique. */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create(['name' => 'Aminata Koné', 'email' => 'aminata@example.ci']);
    $this->colleague = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    $this->outsider = User::factory()->inOrganization()->create();
    $this->agent = User::factory()->staff(StaffRole::Support)->create();
    $this->otherAgent = User::factory()->staff(StaffRole::Support)->create();
    $this->open = fn (array $data = [], ?User $user = null) => app(OpenTicket::class)->handle($user ?? $this->owner, $this->organization, [
        'subject' => 'Accès au BSC', 'body' => 'Je ne vois pas mon dossier.', ...$data,
    ]);
    $this->code = function (Closure $run): string {
        try {
            $run();
        } catch (ActionRefused|InvalidTransition $e) {
            return $e->errorCode;
        }

        return 'aucune erreur';
    };
});

test('un membre ouvre un ticket, même si sa structure est suspendue ; référence, service, pièce jointe et journal sans donnée personnelle', function () {
    $this->organization->forceFill(['verification_status' => VerificationStatus::Suspended])->save();
    $service = Service::factory()->create(['slug' => 'bsc', 'is_published' => true]);

    $ticket = app(OpenTicket::class)->handle($this->colleague->fresh(), $this->organization, [
        'service' => 'bsc', 'subject' => '  Accès au BSC ', 'body' => 'Je ne vois pas mon dossier.', 'status' => 'closed',
    ], uploadOf('capture.png', pngBytes(), 'image/png'));

    expect($ticket->reference)->toBe('TCK-2027-00001')
        ->and($ticket->status)->toBe(TicketStatus::Received)
        ->and($ticket->subject)->toBe('Accès au BSC')
        ->and($ticket->service_id)->toBe($service->id)
        ->and($ticket->email)->toBe($this->colleague->email)
        ->and($ticket->attachment_mime)->toBe('image/png')
        ->and($ticket->attachment_name)->toBe('capture.png');
    Storage::disk('private')->assertExists($ticket->attachment_path);

    $log = ActivityLog::query()->where('action', 'ticket.opened')->sole();
    expect($log->changes)->toBe(['guest' => false, 'service' => 'bsc', 'attachment' => true])
        ->and(json_encode($log->changes))->not->toContain('dossier')->not->toContain($this->colleague->email);

    Notification::assertSentTo([$this->agent, $this->otherAgent], TicketToHandle::class, fn (TicketToHandle $n) => $n->change === 'opened');
    Notification::assertSentTo($this->colleague, TicketUpdated::class, fn (TicketUpdated $n, array $channels) => $n->change === 'opened' && $channels === ['database', 'mail', PushChannel::class]);
});

test('ouverture : validation, service non publié, pièce au type faux, structure étrangère (404), limite par compte', function () {
    Service::factory()->create(['slug' => 'dut', 'is_published' => false]);

    expect(fn () => ($this->open)(['subject' => '', 'body' => str_repeat('a', 5001)]))->toThrow(ValidationException::class)
        ->and(fn () => ($this->open)(['service' => 'dut']))->toThrow(ValidationException::class)
        ->and(fn () => app(OpenTicket::class)->handle($this->owner, $this->organization, ['subject' => 'a', 'body' => 'b'], uploadOf('faux.pdf', 'MZ exécutable')))
        ->toThrow(ValidationException::class);

    try {
        app(OpenTicket::class)->handle($this->outsider, $this->organization, ['subject' => 'a', 'body' => 'b']);
        $this->fail('Structure étrangère acceptée');
    } catch (AuthorizationException $e) {
        expect($e->status())->toBe(404);
    }

    config(['portail.tickets.per_user_per_hour' => 2]);
    ($this->open)();
    ($this->open)();

    try {
        ($this->open)();
        $this->fail('Limite non appliquée');
    } catch (ActionRefused $e) {
        expect($e->errorCode)->toBe('ticket.too_many')->and($e->getStatusCode())->toBe(429)->and($e->getHeaders())->toHaveKey('Retry-After');
    }

    expect(Ticket::query()->count())->toBe(2);
});

test('réponse d’un agent : prise en charge, attribution, demandeur prévenu avec le texte ; la note interne reste invisible', function () {
    $ticket = ($this->open)();
    Notification::fake();

    app(AddTicketNote::class)->handle($ticket, $this->agent, 'Note : client difficile, vérifier le NCC.');
    Notification::assertNothingSent();
    expect($ticket->fresh()->status)->toBe(TicketStatus::Received);

    app(AnswerTicket::class)->handle($ticket, $this->agent, 'Votre dossier est visible dans l’onglet BSC.');
    $ticket->refresh();

    expect($ticket->status)->toBe(TicketStatus::InProgress)
        ->and($ticket->assigned_to)->toBe($this->agent->id)
        ->and($ticket->messages()->count())->toBe(2)
        ->and($ticket->visibleMessages()->pluck('body')->all())->toBe(['Votre dossier est visible dans l’onglet BSC.'])
        ->and(ActivityLog::query()->where('action', 'ticket.note_added')->sole()->changes)->toBeNull()
        ->and(ActivityLog::query()->where('action', 'ticket.replied')->sole()->changes)->toBe(['by' => 'staff', 'attachment' => false]);

    Notification::assertSentTo($this->owner, TicketUpdated::class, function (TicketUpdated $n) {
        $mail = implode("\n", $n->toMail($this->owner)->introLines);

        return $n->change === 'answered' && str_contains($mail, 'onglet BSC') && ! str_contains($mail, 'client difficile');
    });
    Notification::assertSentToTimes($this->owner, TicketUpdated::class, 1);
    Notification::assertNotSentTo([$this->agent, $this->otherAgent], TicketToHandle::class);

    // Une note n'est jamais écrite par un chargeur, ni lue dans les journaux.
    expect(fn () => app(AddTicketNote::class)->handle($ticket, $this->owner, 'x'))->toThrow(AuthorizationException::class)
        ->and(ActivityLog::query()->pluck('changes')->toJson())->not->toContain('NCC');
});

test('prise en charge, reprise par un autre agent et assignation', function () {
    $ticket = ($this->open)();
    Notification::fake();

    app(TakeTicket::class)->handle($ticket, $this->agent);
    expect($ticket->fresh())->status->toBe(TicketStatus::InProgress)->assigned_to->toBe($this->agent->id);
    Notification::assertSentTo($this->owner, TicketUpdated::class, fn (TicketUpdated $n) => $n->change === 'in_progress');

    app(TakeTicket::class)->handle($ticket, $this->otherAgent);
    expect($ticket->fresh()->assigned_to)->toBe($this->otherAgent->id)
        ->and(ActivityLog::query()->where('action', 'ticket.taken')->count())->toBe(2);

    expect(fn () => app(AssignTicket::class)->handle($ticket, $this->agent, User::factory()->staff(StaffRole::Finance)->create()))
        ->toThrow(ActionRefused::class)
        ->and(fn () => app(AssignTicket::class)->handle($ticket, $this->agent, $this->owner))->toThrow(ActionRefused::class);

    $admin = User::factory()->staff(StaffRole::SuperAdmin)->create();
    app(AssignTicket::class)->handle($ticket, $this->otherAgent, $admin);
    expect($ticket->fresh()->assigned_to)->toBe($admin->id)
        ->and(ActivityLog::query()->where('action', 'ticket.assigned')->sole()->changes)->toBe(['assignee' => $admin->uuid]);
    Notification::assertSentTo($admin, TicketToHandle::class, fn (TicketToHandle $n) => $n->change === 'assigned');
});

test('résolu, rouvert par la réponse du demandeur, clos par lui ; plus de réponse ensuite', function () {
    $ticket = ($this->open)();
    app(AssignTicket::class)->handle($ticket, $this->agent, $this->otherAgent);
    app(ResolveTicket::class)->handle($ticket, $this->agent);
    expect($ticket->fresh())->status->toBe(TicketStatus::Resolved)->resolved_at->not->toBeNull();
    Notification::assertSentTo($this->owner, TicketUpdated::class, fn (TicketUpdated $n) => $n->change === 'resolved');

    Notification::fake();
    app(ReplyToTicket::class)->handle($ticket, $this->colleague, 'Toujours pas visible.', uploadOf('releve.pdf'));
    expect($ticket->fresh())->status->toBe(TicketStatus::InProgress)->resolved_at->toBeNull()
        ->and($ticket->visibleMessages()->sole())->from_requester->toBeTrue()->attachment_mime->toBe('application/pdf');
    // Réponse du demandeur : à l'agent assigné seulement.
    Notification::assertSentTo($this->otherAgent, TicketToHandle::class, fn (TicketToHandle $n) => $n->change === 'replied');
    Notification::assertNotSentTo($this->agent, TicketToHandle::class);
    Notification::assertNotSentTo([$this->owner, $this->colleague], TicketUpdated::class);

    expect(fn () => app(ReplyToTicket::class)->handle($ticket, $this->outsider, 'x'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ReplyToTicket::class)->handle($ticket, $this->agent, 'x'))->toThrow(AuthorizationException::class);

    app(CloseTicket::class)->handle($ticket, $this->owner);
    expect($ticket->fresh())->status->toBe(TicketStatus::Closed)->closed_at->not->toBeNull()
        ->and(($this->code)(fn () => app(ReplyToTicket::class)->handle($ticket, $this->owner, 'Encore ?')))->toBe('ticket.closed')
        ->and(($this->code)(fn () => app(AnswerTicket::class)->handle($ticket, $this->agent, 'Réponse')))->toBe('ticket.closed')
        ->and(($this->code)(fn () => app(TakeTicket::class)->handle($ticket, $this->agent)))->toBe('ticket.closed')
        ->and(($this->code)(fn () => app(CloseTicket::class)->handle($ticket, $this->owner)))->toBe('ticket.invalid_transition')
        ->and(($this->code)(fn () => app(ResolveTicket::class)->handle($ticket, $this->agent)))->toBe('ticket.invalid_transition')
        ->and(TicketAbilities::for($this->owner, $ticket->fresh()))->toBe(['can_reply' => false, 'can_close' => false]);

    // La note interne reste possible sur un ticket clos.
    app(AddTicketNote::class)->handle($ticket, $this->agent, 'Clos sans suite.');
    expect($ticket->messages()->where('is_internal', true)->count())->toBe(1);
});

test('fermeture automatique : résolus depuis plus de 7 jours seulement, demandeur prévenu ; rejouable', function () {
    $old = Ticket::factory()->openedBy($this->owner, $this->organization)->status(TicketStatus::Resolved)->create(['resolved_at' => now()->subDays(8)]);
    $recent = Ticket::factory()->openedBy($this->owner, $this->organization)->status(TicketStatus::Resolved)->create(['resolved_at' => now()->subDays(3)]);
    $inProgress = Ticket::factory()->openedBy($this->owner, $this->organization)->status(TicketStatus::InProgress)->create(['updated_at' => now()->subMonth()]);
    $guest = Ticket::factory()->status(TicketStatus::Resolved)->create(['resolved_at' => now()->subDays(10), 'email' => 'invite@example.ci']);

    $this->artisan('portail:close-tickets')->expectsOutputToContain('Tickets clôturés : 2.')->assertSuccessful();

    expect($old->fresh()->status)->toBe(TicketStatus::Closed)
        ->and($guest->fresh()->status)->toBe(TicketStatus::Closed)
        ->and($recent->fresh()->status)->toBe(TicketStatus::Resolved)
        ->and($inProgress->fresh()->status)->toBe(TicketStatus::InProgress)
        ->and($old->statusHistories()->first()->comment)->toBe('auto');
    Notification::assertSentTo($this->owner, TicketUpdated::class, fn (TicketUpdated $n) => $n->change === 'auto_closed' && $n->toArray($this->owner)['event'] === 'closed');
    Notification::assertSentOnDemand(TicketRequesterMail::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'invite@example.ci' && $n->change === 'auto_closed');

    $this->artisan('portail:close-tickets')->expectsOutputToContain('Tickets clôturés : 0.');
});

test('droits par rôle : demandeur et membres, agents support et super administrateur ; les autres reçoivent 404', function () {
    $ticket = ($this->open)();
    $admin = User::factory()->staff(StaffRole::SuperAdmin)->create();
    $finance = User::factory()->staff(StaffRole::Finance)->create();
    $inactive = User::factory()->staff(StaffRole::Support)->create(['is_active' => false]);

    foreach ([$this->owner, $this->colleague, $this->agent, $admin] as $user) {
        expect(Gate::forUser($user)->allows('view', $ticket))->toBeTrue();
    }

    foreach ([$this->outsider, $finance, $inactive] as $user) {
        expect(Gate::forUser($user)->inspect('view', $ticket)->status())->toBe(404);
    }

    expect(Gate::forUser($admin)->allows('answer', $ticket))->toBeTrue()
        ->and(Gate::forUser($finance)->allows('answer', $ticket))->toBeFalse()
        ->and(Gate::forUser($this->owner)->allows('viewAny', Ticket::class))->toBeFalse()
        ->and(Gate::forUser($this->agent)->allows('viewAny', Ticket::class))->toBeTrue()
        ->and(Gate::forUser($this->agent)->allows('close', $ticket))->toBeFalse()
        ->and(TicketAbilities::for($this->colleague, $ticket))->toBe(['can_reply' => true, 'can_close' => true]);

    expect(fn () => app(ResolveTicket::class)->handle($ticket, $finance))->toThrow(AuthorizationException::class)
        ->and(fn () => app(TakeTicket::class)->handle($ticket, $this->owner))->toThrow(AuthorizationException::class);
});
