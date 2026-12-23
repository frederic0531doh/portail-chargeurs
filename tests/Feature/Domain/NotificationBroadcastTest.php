<?php

use App\Actions\Notice\SendNotificationBroadcast;
use App\Enums\BroadcastChannel;
use App\Enums\NoticePushTarget;
use App\Enums\StaffRole;
use App\Exceptions\ActionRefused;
use App\Jobs\Notice\SendNotificationBroadcastJob;
use App\Models\ActivityLog;
use App\Models\Device;
use App\Models\NotificationBroadcast;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Notice\BroadcastMessage;
use App\Services\Push\PushChannel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

/** Envois ciblés de l'OIC (`/admin/notifications`) : ciblage, canaux, file par lots, historique sans adresse. */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->editor = User::factory()->staff(StaffRole::Editor)->create();
    $this->message = ['title_fr' => 'Fermeture exceptionnelle', 'title_en' => 'Exceptional closure', 'body_fr' => 'Le guichet sera fermé lundi.', 'body_en' => null];
    $this->send = fn (array $data, ?User $by = null) => app(SendNotificationBroadcast::class)->handle($by ?? $this->editor, [...$this->message, ...$data]);
});

test('envoi à tous, en push et par e-mail : historique enregistré, file, destinataires de NoticeRecipients', function () {
    Notification::fake();
    $first = User::factory()->inOrganization()->create(['locale' => 'en']);
    $second = User::factory()->inOrganization()->create();
    Device::factory()->for($first)->create();
    $inactive = User::factory()->inOrganization()->create(['is_active' => false]);
    $unverified = User::factory()->unverified()->inOrganization()->create();

    $broadcast = ($this->send)(['channels' => ['push', 'mail'], 'target' => 'all']);

    expect($broadcast->fresh())
        ->recipients->toBe(2)->devices->toBe(1)->target->toBe(NoticePushTarget::All)->sent_by->toBe($this->editor->id)
        ->completed_at->not->toBeNull()
        ->and($broadcast->channels->all())->toBe([BroadcastChannel::Push, BroadcastChannel::Mail])
        ->and(ActivityLog::query()->where('action', 'notification_broadcast.sent')->sole()->changes)
        ->toBe(['target' => 'all', 'channels' => ['push', 'mail'], 'recipients' => 2])
        ->and(json_encode($broadcast->fresh()->toArray()))->not->toContain($first->email)->not->toContain($second->email);

    Notification::assertSentTo([$first, $second], BroadcastMessage::class, fn (BroadcastMessage $n, array $channels) => $channels === ['database', PushChannel::class, 'mail']);
    Notification::assertNotSentTo([$inactive, $unverified, $this->editor], BroadcastMessage::class);

    $message = new BroadcastMessage($broadcast);
    app()->setLocale('en');
    expect($message->toArray($first))->toMatchArray(['type' => 'broadcast', 'uuid' => $broadcast->uuid, 'title' => 'Exceptional closure', 'body' => 'Le guichet sera fermé lundi.']);
});

test('e-mail seul, à une structure ou à un profil', function () {
    Notification::fake();
    $organization = Organization::factory()->verified()->create();
    $member = User::factory()->inOrganization($organization)->create();
    $carrier = User::factory()->inOrganization(Organization::factory()->carrier()->create())->create();

    $broadcast = ($this->send)(['channels' => ['mail'], 'target' => 'organization', 'organization' => $organization->uuid]);
    expect($broadcast->target_organization_id)->toBe($organization->id)->and($broadcast->devices)->toBe(0);
    Notification::assertSentTo($member, BroadcastMessage::class, fn (BroadcastMessage $n, array $channels) => $channels === ['mail']);
    Notification::assertNotSentTo($carrier, BroadcastMessage::class);

    Notification::fake();
    ($this->send)(['channels' => ['push'], 'target' => 'profile', 'profile' => 'carrier']);
    Notification::assertSentTo($carrier, BroadcastMessage::class, fn (BroadcastMessage $n, array $channels) => $channels === ['database', PushChannel::class]);
    Notification::assertNotSentTo($member, BroadcastMessage::class);
    expect(NotificationBroadcast::query()->count())->toBe(2);
});

test('l’envoi part en file après l’enregistrement', function () {
    Queue::fake();
    User::factory()->inOrganization()->create();

    $broadcast = ($this->send)(['channels' => ['push'], 'target' => 'all']);

    Queue::assertPushed(SendNotificationBroadcastJob::class, fn (SendNotificationBroadcastJob $job) => $job->broadcast->is($broadcast));
    expect($broadcast->fresh()->completed_at)->toBeNull();
});

test('validation, aucun destinataire, droits : editor et super_admin seulement', function () {
    User::factory()->inOrganization()->create();

    expect(fn () => ($this->send)(['channels' => [], 'target' => 'all']))->toThrow(ValidationException::class)
        ->and(fn () => ($this->send)(['channels' => ['sms'], 'target' => 'all']))->toThrow(ValidationException::class)
        ->and(fn () => ($this->send)(['channels' => ['push'], 'target' => 'all', 'title_fr' => '']))->toThrow(ValidationException::class)
        ->and(fn () => ($this->send)(['channels' => ['push'], 'target' => 'organization']))->toThrow(ValidationException::class);

    $empty = Organization::factory()->verified()->create();

    try {
        ($this->send)(['channels' => ['push'], 'target' => 'organization', 'organization' => $empty->uuid]);
        $this->fail('Envoi sans destinataire');
    } catch (ActionRefused $e) {
        expect($e->errorCode)->toBe('broadcast.no_recipients')->and($e->getStatusCode())->toBe(422);
    }

    expect(NotificationBroadcast::query()->count())->toBe(0);
    ($this->send)(['channels' => ['push'], 'target' => 'all'], User::factory()->staff(StaffRole::SuperAdmin)->create());

    expect(fn () => ($this->send)(['channels' => ['push'], 'target' => 'all'], User::factory()->staff(StaffRole::Support)->create()))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->send)(['channels' => ['push'], 'target' => 'all'], User::factory()->inOrganization()->create()))
        ->toThrow(AuthorizationException::class);
});
