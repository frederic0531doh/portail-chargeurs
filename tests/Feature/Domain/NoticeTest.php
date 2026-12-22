<?php

use App\Actions\Notice\CreateNotice;
use App\Actions\Notice\DeleteNotice;
use App\Actions\Notice\PublishNotice;
use App\Actions\Notice\SendNoticePush;
use App\Actions\Notice\UnpublishNotice;
use App\Actions\Notice\UpdateNotice;
use App\Actions\Service\SaveFaq;
use App\Enums\NoticeKind;
use App\Enums\NoticePushTarget;
use App\Enums\ShipperProfile;
use App\Enums\StaffRole;
use App\Exceptions\ActionRefused;
use App\Jobs\Notice\SendNoticePushJob;
use App\Models\ActivityLog;
use App\Models\Device;
use App\Models\Faq;
use App\Models\Notice;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Notice\NoticeBroadcast;
use App\Services\Push\PushChannel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->editor = User::factory()->staff(StaffRole::Editor)->create();
});

/** Code d'une erreur métier levée par `$run`. */
function noticeRefusal(Closure $run): string
{
    try {
        $run();
    } catch (ActionRefused $e) {
        return $e->errorCode;
    }

    return 'aucune erreur';
}

/**
 * Champs en erreur de validation levée par `$run`.
 *
 * @return list<string>
 */
function noticeErrors(Closure $run): array
{
    try {
        $run();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

/** @return array<string, mixed>|null modifications de la dernière entrée du journal pour cette action */
function noticeLog(string $action): ?array
{
    return ActivityLog::query()->where('action', $action)->latest('id')->first()?->changes;
}

test('les avis sont réservés aux éditeurs et aux super administrateurs actifs', function () {
    $notice = Notice::factory()->create();
    $abilities = ['viewAny' => Notice::class, 'create' => Notice::class, 'update' => $notice, 'publish' => $notice, 'delete' => $notice, 'sendPush' => $notice];
    $allowed = [
        $this->editor,
        User::factory()->staff(StaffRole::SuperAdmin)->create(),
    ];
    $refused = [
        User::factory()->staff(StaffRole::BscOfficer)->create(),
        User::factory()->staff(StaffRole::Editor)->create(['is_active' => false]),
        User::factory()->inOrganization()->create(),
    ];

    foreach ($abilities as $ability => $subject) {
        foreach ($allowed as $user) {
            expect(Gate::forUser($user)->allows($ability, $subject))->toBeTrue();
        }

        foreach ($refused as $user) {
            expect(Gate::forUser($user)->allows($ability, $subject))->toBeFalse();
        }
    }
});

test('un agent sans le rôle éditeur ne peut ni créer, ni publier, ni envoyer un avis', function () {
    $officer = User::factory()->staff(StaffRole::BscOfficer)->create();
    $notice = Notice::factory()->create();

    expect(fn () => app(CreateNotice::class)->handle($officer, ['kind' => 'info', 'title_fr' => 'Titre', 'body_fr' => 'Texte']))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(UpdateNotice::class)->handle($notice, $officer, ['title_fr' => 'Autre']))->toThrow(AuthorizationException::class)
        ->and(fn () => app(PublishNotice::class)->handle($notice, $officer))->toThrow(AuthorizationException::class)
        ->and(fn () => app(UnpublishNotice::class)->handle($notice, $officer))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteNotice::class)->handle($notice, $officer))->toThrow(AuthorizationException::class)
        ->and(fn () => app(SendNoticePush::class)->handle($notice, $officer, ['target' => 'all']))->toThrow(AuthorizationException::class);

    expect(Notice::query()->count())->toBe(1);
});

test('un avis est créé non publié et journalisé sans son texte', function () {
    $notice = app(CreateNotice::class)->handle($this->editor, [
        'kind' => 'maintenance',
        'title_fr' => 'Titre FR',
        'body_fr' => 'Texte FR',
        'starts_at' => '2027-01-05 08:00:00',
        'ends_at' => '2027-01-05 12:00:00',
        'is_published' => true,
        'push_sent_at' => now(),
    ]);

    expect($notice->kind)->toBe(NoticeKind::Maintenance)
        ->and($notice->is_published)->toBeFalse()
        ->and($notice->published_at)->toBeNull()
        ->and($notice->push_sent_at)->toBeNull()
        ->and($notice->uuid)->not->toBeNull()
        ->and(noticeLog('notice.created'))->toBe(['kind' => 'maintenance']);

    $log = ActivityLog::query()->where('action', 'notice.created')->first();
    expect($log->user_id)->toBe($this->editor->id)
        ->and(json_encode($log->changes))->not->toContain('Titre FR');
});

test('la création exige le type, le titre et le texte français, et une fin après le début', function () {
    expect(noticeErrors(fn () => app(CreateNotice::class)->handle($this->editor, ['kind' => 'other'])))
        ->toEqualCanonicalizing(['kind', 'title_fr', 'body_fr'])
        ->and(noticeErrors(fn () => app(CreateNotice::class)->handle($this->editor, [
            'kind' => 'info', 'title_fr' => 'Titre', 'body_fr' => 'Texte', 'starts_at' => '2027-01-05 08:00', 'ends_at' => '2027-01-05 08:00',
        ])))->toBe(['ends_at'])
        ->and(noticeErrors(fn () => app(CreateNotice::class)->handle($this->editor, [
            'kind' => 'info', 'title_fr' => str_repeat('a', 256), 'body_fr' => 'Texte', 'ends_at' => 'pas une date',
        ])))->toEqualCanonicalizing(['title_fr', 'ends_at'])
        ->and(Notice::query()->count())->toBe(0);
});

test('la modification ne change que les champs fournis et journalise les dates sans texte', function () {
    $notice = Notice::factory()->create(['title_fr' => 'Ancien', 'body_fr' => 'Texte', 'starts_at' => '2027-01-05 08:00:00']);

    expect(app(UpdateNotice::class)->handle($notice, $this->editor, ['title_fr' => 'Nouveau', 'ends_at' => '2027-01-06 08:00:00']))->toBeTrue()
        ->and($notice->fresh()->title_fr)->toBe('Nouveau')
        ->and($notice->fresh()->body_fr)->toBe('Texte');

    $changes = noticeLog('notice.updated');
    expect($changes['fields'])->toEqualCanonicalizing(['title_fr', 'ends_at'])
        ->and($changes['before'])->toBe(['ends_at' => null])
        ->and($changes['after'])->toBe(['ends_at' => '2027-01-06T08:00:00+00:00'])
        ->and(json_encode($changes))->not->toContain('Nouveau');

    expect(app(UpdateNotice::class)->handle($notice->fresh(), $this->editor, ['title_fr' => 'Nouveau']))->toBeFalse()
        ->and(ActivityLog::query()->where('action', 'notice.updated')->count())->toBe(1);
});

test('la modification contrôle la période avec les dates actuelles de l’avis', function () {
    $notice = Notice::factory()->create(['starts_at' => '2027-01-05 08:00:00']);

    expect(noticeErrors(fn () => app(UpdateNotice::class)->handle($notice, $this->editor, ['ends_at' => '2027-01-04 08:00:00'])))->toBe(['ends_at'])
        ->and(noticeErrors(fn () => app(UpdateNotice::class)->handle($notice, $this->editor, ['title_fr' => '', 'body_fr' => null])))
        ->toEqualCanonicalizing(['title_fr', 'body_fr'])
        ->and(app(UpdateNotice::class)->handle($notice, $this->editor, ['starts_at' => null, 'ends_at' => '2027-01-04 08:00:00']))->toBeTrue();
});

test('la publication garde la date de la première publication', function () {
    $this->travelTo('2026-12-22 09:00:00');
    $notice = Notice::factory()->unpublished()->create();

    expect(app(PublishNotice::class)->handle($notice, $this->editor))->toBeTrue()
        ->and($notice->is_published)->toBeTrue()
        ->and($notice->published_at->toDateTimeString())->toBe('2026-12-22 09:00:00')
        ->and(noticeLog('notice.published'))->toBe(['from' => 'unpublished', 'to' => 'published'])
        ->and(app(PublishNotice::class)->handle($notice, $this->editor))->toBeFalse();

    $this->travelTo('2026-12-23 10:00:00');
    expect(app(UnpublishNotice::class)->handle($notice, $this->editor))->toBeTrue()
        ->and(noticeLog('notice.unpublished'))->toBe(['from' => 'published', 'to' => 'unpublished'])
        ->and(app(UnpublishNotice::class)->handle($notice, $this->editor))->toBeFalse()
        ->and(app(PublishNotice::class)->handle($notice, $this->editor))->toBeTrue()
        ->and($notice->fresh()->published_at->toDateTimeString())->toBe('2026-12-22 09:00:00')
        ->and($notice->fresh()->displayedAt()->toDateTimeString())->toBe('2026-12-22 09:00:00')
        ->and(ActivityLog::query()->where('action', 'notice.published')->count())->toBe(2);
});

test('un avis échu ne se publie pas', function () {
    $notice = Notice::factory()->unpublished()->create(['ends_at' => now()->subHour()]);

    expect(noticeRefusal(fn () => app(PublishNotice::class)->handle($notice, $this->editor)))->toBe('notice.expired')
        ->and($notice->fresh()->is_published)->toBeFalse();
});

test('l’ordre d’affichage suit le début, puis la publication, puis la création', function () {
    $older = Notice::factory()->create(['starts_at' => '2026-12-01 08:00:00', 'created_at' => '2026-11-01 08:00:00']);
    $published = Notice::factory()->create(['created_at' => '2026-11-01 08:00:00']);
    $published->forceFill(['published_at' => '2026-12-10 08:00:00'])->save();
    $legacy = Notice::factory()->create(['created_at' => '2026-12-05 08:00:00']);

    expect(Notice::query()->latestFirst()->pluck('id')->all())->toBe([$published->id, $legacy->id, $older->id]);
});

test('le retrait est doux et journalisé', function () {
    $notice = Notice::factory()->create();

    app(DeleteNotice::class)->handle($notice, $this->editor);

    expect(Notice::query()->find($notice->id))->toBeNull()
        ->and(Notice::withTrashed()->find($notice->id)->deleted_at)->not->toBeNull()
        ->and(noticeLog('notice.deleted'))->toBe(['was_published' => true]);
});

test('l’envoi à tous vise les chargeurs actifs et vérifiés, et journalise la cible', function () {
    Notification::fake();
    $notice = Notice::factory()->create(['title_fr' => 'Titre confidentiel', 'body_fr' => 'Texte']);
    $first = User::factory()->inOrganization()->create();
    $second = User::factory()->inOrganization(Organization::factory()->create())->create();
    Device::factory()->for($first)->create();
    $inactive = User::factory()->inOrganization()->create(['is_active' => false]);
    $unverified = User::factory()->unverified()->inOrganization()->create();
    $withoutOrganization = User::factory()->create();
    $staff = User::factory()->staff(StaffRole::SuperAdmin)->create();

    expect(app(SendNoticePush::class)->handle($notice, $this->editor, ['target' => 'all']))->toBe(2);

    Notification::assertSentTo([$first, $second], NoticeBroadcast::class, fn (NoticeBroadcast $notification, array $channels) => $notification->notice->is($notice) && $channels === ['database', PushChannel::class]);
    Notification::assertNotSentTo([$inactive, $unverified, $withoutOrganization, $staff, $this->editor], NoticeBroadcast::class);

    $notice->refresh();
    expect($notice->push_sent_at)->not->toBeNull()
        ->and($notice->push_target)->toBe(NoticePushTarget::All)
        ->and($notice->push_recipients)->toBe(2)
        ->and(noticeLog('notice.push_sent'))->toBe(['target' => 'all', 'recipients' => 2, 'devices' => 1])
        ->and(json_encode(noticeLog('notice.push_sent')))->not->toContain('confidentiel');
});

test('l’envoi par profil ne vise que les structures de ce profil', function () {
    Notification::fake();
    $notice = Notice::factory()->create();
    $carrier = User::factory()->inOrganization(Organization::factory()->carrier()->create())->create();
    $importer = User::factory()->inOrganization()->create();

    expect(app(SendNoticePush::class)->handle($notice, $this->editor, ['target' => 'profile', 'profile' => 'carrier']))->toBe(1);

    Notification::assertSentTo($carrier, NoticeBroadcast::class);
    Notification::assertNotSentTo($importer, NoticeBroadcast::class);
    expect($notice->fresh()->push_target_profile)->toBe(ShipperProfile::Carrier)
        ->and(noticeLog('notice.push_sent'))->toBe(['target' => 'profile', 'profile' => 'carrier', 'recipients' => 1, 'devices' => 0]);
});

test('l’envoi à une structure ne vise que ses membres', function () {
    Notification::fake();
    $notice = Notice::factory()->create();
    $organization = Organization::factory()->verified()->create();
    $member = User::factory()->inOrganization($organization)->create();
    $other = User::factory()->inOrganization()->create();

    expect(app(SendNoticePush::class)->handle($notice, $this->editor, ['target' => 'organization', 'organization' => $organization->uuid]))->toBe(1);

    Notification::assertSentTo($member, NoticeBroadcast::class);
    Notification::assertNotSentTo($other, NoticeBroadcast::class);
    expect($notice->fresh()->pushTargetOrganization->is($organization))->toBeTrue()
        ->and(noticeLog('notice.push_sent')['organization'])->toBe($organization->uuid);
});

test('l’envoi part en file après l’enregistrement', function () {
    Queue::fake();
    $notice = Notice::factory()->create();
    User::factory()->inOrganization()->create();

    app(SendNoticePush::class)->handle($notice, $this->editor, ['target' => 'all']);

    Queue::assertPushed(SendNoticePushJob::class, fn (SendNoticePushJob $job) => $job->notice->is($notice));
});

test('le ciblage est validé', function () {
    $notice = Notice::factory()->create();

    expect(noticeErrors(fn () => app(SendNoticePush::class)->handle($notice, $this->editor, [])))->toBe(['target'])
        ->and(noticeErrors(fn () => app(SendNoticePush::class)->handle($notice, $this->editor, ['target' => 'profile', 'profile' => 'pirate'])))->toBe(['profile'])
        ->and(noticeErrors(fn () => app(SendNoticePush::class)->handle($notice, $this->editor, ['target' => 'organization'])))->toBe(['organization'])
        ->and(noticeErrors(fn () => app(SendNoticePush::class)->handle($notice, $this->editor, ['target' => 'organization', 'organization' => '0195f3a0-0000-7000-8000-000000000000'])))->toBe(['organization'])
        ->and($notice->fresh()->push_sent_at)->toBeNull();
});

test('un avis non publié, échu, déjà envoyé ou sans destinataire n’est pas envoyé', function () {
    Notification::fake();
    User::factory()->inOrganization()->create();
    $send = fn (Notice $notice, array $data = ['target' => 'all']) => noticeRefusal(fn () => app(SendNoticePush::class)->handle($notice, $this->editor, $data));

    expect($send(Notice::factory()->unpublished()->create()))->toBe('notice.push_unpublished')
        ->and($send(Notice::factory()->create(['ends_at' => now()->subMinute()])))->toBe('notice.push_expired')
        ->and($send(Notice::factory()->create(), ['target' => 'profile', 'profile' => 'carrier']))->toBe('notice.push_no_recipients');

    $notice = Notice::factory()->create(['starts_at' => now()->addDay()]); // annonce à venir : envoi permis
    expect(app(SendNoticePush::class)->handle($notice, $this->editor, ['target' => 'all']))->toBe(1)
        ->and($send($notice))->toBe('notice.push_already_sent');

    Notification::assertCount(1);
    expect(ActivityLog::query()->where('action', 'notice.push_sent')->count())->toBe(1)
        ->and(Notice::query()->whereNotNull('push_sent_at')->count())->toBe(1);
});

test('la notification reprend l’avis dans la langue du destinataire, sans e-mail', function () {
    $notice = Notice::factory()->create(['kind' => NoticeKind::Alert, 'title_fr' => 'Titre', 'title_en' => 'Title', 'body_fr' => '<b>Texte</b>   long']);
    $user = User::factory()->create();
    $notification = new NoticeBroadcast($notice);

    expect($notification->via($user))->toBe(['database', PushChannel::class])
        ->and($notification->toArray($user))->toBe(['type' => 'notice', 'uuid' => $notice->uuid, 'kind' => 'alert', 'title' => 'Titre', 'body' => 'Texte long']);

    app()->setLocale('en');
    $push = $notification->toPush($user);
    expect($push->title)->toBe('Title')
        ->and($push->body)->toBe('Texte long')
        ->and($push->data)->toBe(['type' => 'notice', 'uuid' => $notice->uuid, 'kind' => 'alert']);
});

test('le job n’envoie rien pour un avis retiré ou dépublié entre-temps', function () {
    Notification::fake();
    User::factory()->inOrganization()->create();
    $notice = Notice::factory()->create();
    $notice->forceFill(['push_target' => NoticePushTarget::All, 'push_sent_at' => now()])->save();

    $notice->forceFill(['is_published' => false])->save();
    (new SendNoticePushJob($notice))->handle();
    Notification::assertNothingSent();

    $notice->forceFill(['is_published' => true])->save();
    (new SendNoticePushJob($notice))->handle();
    Notification::assertCount(1);
});

test('SaveFaq indique si une question modifiée a changé', function () {
    $faq = app(SaveFaq::class)->handle(null, $this->editor, ['question_fr' => 'Question', 'answer_fr' => 'Réponse']);
    expect($faq->wasRecentlyCreated)->toBeTrue();

    $same = app(SaveFaq::class)->handle(Faq::query()->find($faq->id), $this->editor, ['question_fr' => 'Question', 'answer_fr' => 'Réponse']);
    expect($same->wasChanged())->toBeFalse();

    $changed = app(SaveFaq::class)->handle($same, $this->editor, ['question_fr' => 'Autre question', 'answer_fr' => 'Réponse']);
    expect($changed->wasChanged())->toBeTrue()
        ->and($changed->wasChanged('question_fr'))->toBeTrue()
        ->and($changed->wasChanged('answer_fr'))->toBeFalse();

    $again = app(SaveFaq::class)->handle($changed, $this->editor, ['question_fr' => 'Autre question', 'answer_fr' => 'Réponse']);
    expect($again->wasChanged())->toBeFalse();
});
