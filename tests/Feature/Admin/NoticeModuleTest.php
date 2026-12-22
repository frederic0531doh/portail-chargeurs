<?php

use App\Enums\NoticeKind;
use App\Enums\NoticePushTarget;
use App\Enums\StaffRole;
use App\Jobs\Notice\SendNoticePushJob;
use App\Models\ActivityLog;
use App\Models\Notice;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->editor = confirmedAgent(StaffRole::Editor);
});

/** Journal écrit par l'agent pour cet avis. */
function noticeLogged(string $action, Notice $notice, User $by): bool
{
    return ActivityLog::query()->where('action', $action)->where('user_id', $by->id)->whereMorphedTo('subject', $notice)->exists();
}

/** @return array<string, string> */
function noticeForm(array $overrides = []): array
{
    return [...['kind' => 'maintenance', 'title_fr' => 'Titre saisi', 'title_en' => '', 'body_fr' => 'Texte saisi', 'body_en' => '', 'starts_at' => '', 'ends_at' => ''], ...$overrides];
}

test('la liste filtre les avis par statut et par type, et le menu mène au module', function () {
    Notice::factory()->unpublished()->create(['title_fr' => 'Avis brouillon']);
    Notice::factory()->create(['title_fr' => 'Avis en cours', 'kind' => NoticeKind::Alert]);
    Notice::factory()->create(['title_fr' => 'Avis à venir', 'starts_at' => now()->addWeek()]);
    Notice::factory()->create(['title_fr' => 'Avis échu', 'ends_at' => now()->subDay()]);
    $this->actingAs($this->editor);

    $this->get(route('admin.notices.index'))->assertOk()
        ->assertSee('Avis brouillon')->assertSee('Avis échu')->assertSee('Non envoyé')->assertSee('À fournir')
        ->assertSeeHtml('href="'.route('admin.notices.index').'"');
    $this->get(route('admin.notices.index', ['statut' => 'brouillons']))->assertSee('Avis brouillon')->assertDontSee('Avis en cours');
    $this->get(route('admin.notices.index', ['statut' => 'publies']))->assertSee('Avis en cours')->assertDontSee('Avis à venir')->assertDontSee('Avis échu');
    $this->get(route('admin.notices.index', ['statut' => 'a-venir']))->assertSee('Avis à venir')->assertDontSee('Avis en cours');
    $this->get(route('admin.notices.index', ['statut' => 'echus']))->assertSee('Avis échu')->assertDontSee('Avis brouillon');
    $this->get(route('admin.notices.index', ['type' => 'alert']))->assertSee('Avis en cours')->assertDontSee('Avis brouillon');
});

test('un éditeur crée un avis non publié, lu à l’heure d’Abidjan', function () {
    $this->actingAs($this->editor)->post(route('admin.notices.store'), noticeForm(['starts_at' => '2027-01-10T08:00', 'ends_at' => '2027-01-12T18:00']))
        ->assertSessionHas('success');

    $notice = Notice::query()->sole();
    expect($notice)->is_published->toBeFalse()->kind->toBe(NoticeKind::Maintenance)->title_en->toBeNull()
        ->and($notice->starts_at->toDateTimeString())->toBe('2027-01-10 08:00:00')
        ->and(noticeLogged('notice.created', $notice, $this->editor))->toBeTrue();

    $this->get(route('admin.notices.show', $notice))->assertOk()->assertSee('Publier l’avis')
        ->assertSee(__('domain.notice_push_unpublished'));
});

test('la création signale le titre manquant et une fin antérieure au début', function () {
    $this->actingAs($this->editor)->from(route('admin.notices.create'))
        ->post(route('admin.notices.store'), noticeForm(['title_fr' => ' ']))
        ->assertRedirect(route('admin.notices.create'))->assertSessionHasErrors('title_fr');

    $this->post(route('admin.notices.store'), noticeForm(['starts_at' => '2027-01-10T08:00', 'ends_at' => '2027-01-09T08:00']))
        ->assertSessionHasErrors(['ends_at' => __('domain.notice_ends_before_start')]);

    expect(Notice::query()->count())->toBe(0);
});

test('un éditeur modifie un avis, et un envoi identique ne change rien', function () {
    $notice = Notice::factory()->unpublished()->create(['kind' => NoticeKind::Info, 'title_fr' => 'Titre', 'body_fr' => 'Texte']);
    $this->actingAs($this->editor);

    $this->get(route('admin.notices.edit', $notice))->assertOk()->assertSee('Anglais : titre et texte');

    $this->put(route('admin.notices.update', $notice), noticeForm(['kind' => 'info', 'title_fr' => 'Titre', 'body_fr' => 'Texte']))
        ->assertSessionHas('info', 'Aucune modification.');
    expect(noticeLogged('notice.updated', $notice, $this->editor))->toBeFalse();

    $this->put(route('admin.notices.update', $notice), noticeForm(['kind' => 'alert', 'title_fr' => 'Titre', 'body_fr' => 'Texte', 'title_en' => 'Title']))
        ->assertRedirect(route('admin.notices.show', $notice))->assertSessionHas('success');
    expect($notice->fresh())->kind->toBe(NoticeKind::Alert)->title_en->toBe('Title')
        ->and(noticeLogged('notice.updated', $notice, $this->editor))->toBeTrue();
});

test('la modification refuse une fin antérieure au début', function () {
    $notice = Notice::factory()->create(['starts_at' => '2027-01-10 08:00:00']);

    $this->actingAs($this->editor)->put(route('admin.notices.update', $notice), noticeForm(['starts_at' => '2027-01-10T08:00', 'ends_at' => '2027-01-10T08:00']))
        ->assertSessionHasErrors('ends_at');

    expect($notice->fresh()->ends_at)->toBeNull();
});

test('un éditeur publie, retire de la publication puis supprime un avis', function () {
    $notice = Notice::factory()->unpublished()->create();
    $this->actingAs($this->editor);

    $this->post(route('admin.notices.publish', $notice))->assertSessionHas('success');
    expect($notice->fresh())->is_published->toBeTrue()->published_at->not->toBeNull()
        ->and(noticeLogged('notice.published', $notice, $this->editor))->toBeTrue();
    $this->post(route('admin.notices.publish', $notice))->assertSessionHas('info', 'Aucune modification.');

    $this->post(route('admin.notices.unpublish', $notice))->assertSessionHas('success');
    expect($notice->fresh()->is_published)->toBeFalse()->and(noticeLogged('notice.unpublished', $notice, $this->editor))->toBeTrue();

    $this->delete(route('admin.notices.destroy', $notice))->assertRedirect(route('admin.notices.index'))->assertSessionHas('success');
    expect($notice->fresh()->trashed())->toBeTrue()->and(noticeLogged('notice.deleted', $notice, $this->editor))->toBeTrue();
    $this->get(route('admin.notices.show', $notice))->assertNotFound();
});

test('publier un avis échu est refusé avec un message', function () {
    $notice = Notice::factory()->unpublished()->create(['ends_at' => now()->subDay()]);

    $this->actingAs($this->editor)->post(route('admin.notices.publish', $notice))
        ->assertRedirect(route('admin.notices.show', $notice))->assertSessionHas('error', __('domain.notice_expired'));

    expect($notice->fresh()->is_published)->toBeFalse();
});

test('un éditeur envoie un avis en notification push à une structure, une seule fois', function () {
    Queue::fake();
    $organization = Organization::factory()->verified()->create(['legal_name' => 'Structure ciblée']);
    User::factory()->count(2)->inOrganization($organization)->create();
    User::factory()->inOrganization()->create();
    $notice = Notice::factory()->create();
    $this->actingAs($this->editor);

    $this->get(route('admin.notices.show', $notice))->assertSee('Envoyer en notification push')->assertSee('Envoi unique et définitif')->assertSee('Structure ciblée');

    $this->post(route('admin.notices.push', $notice), ['target' => 'organization', 'organization' => $organization->uuid])
        ->assertRedirect(route('admin.notices.show', $notice))->assertSessionHas('success', 'Avis envoyé en notification push à 2 chargeurs.');

    Queue::assertPushed(SendNoticePushJob::class);
    expect($notice->fresh())->push_sent_at->not->toBeNull()->push_target->toBe(NoticePushTarget::Organization)->push_recipients->toBe(2)
        ->and(noticeLogged('notice.push_sent', $notice, $this->editor))->toBeTrue();

    $this->get(route('admin.notices.show', $notice))->assertSee('Une structure : Structure ciblée')->assertSee('2 chargeurs')
        ->assertDontSee('Envoyer définitivement');
    $this->post(route('admin.notices.push', $notice), ['target' => 'all'])->assertSessionHas('error', __('domain.notice_push_already_sent'));
    Queue::assertPushed(SendNoticePushJob::class, 1);
});

test('chaque refus de l’envoi push est signalé en message d’erreur', function (Closure $notice, array $data, string $message) {
    Queue::fake();
    User::factory()->inOrganization()->create();
    $notice = $notice();

    $this->actingAs($this->editor)->post(route('admin.notices.push', $notice), $data)
        ->assertRedirect(route('admin.notices.show', $notice))->assertSessionHas('error', __($message));

    Queue::assertNothingPushed();
})->with([
    'non publié' => [fn () => Notice::factory()->unpublished()->create(), ['target' => 'all'], 'domain.notice_push_unpublished'],
    'échu' => [fn () => Notice::factory()->create(['ends_at' => now()->subHour()]), ['target' => 'all'], 'domain.notice_push_expired'],
    'déjà envoyé' => [fn () => tap(Notice::factory()->create(), fn (Notice $notice) => $notice->forceFill(['push_sent_at' => now(), 'push_target' => 'all', 'push_recipients' => 1])->save()), ['target' => 'all'], 'domain.notice_push_already_sent'],
    'sans destinataire' => [fn () => Notice::factory()->create(), ['target' => 'profile', 'profile' => 'exporter'], 'domain.notice_push_no_recipients'],
]);

test('l’envoi push exige une cible valide', function () {
    $notice = Notice::factory()->create();

    $this->actingAs($this->editor)->post(route('admin.notices.push', $notice), ['_action' => 'envoi-push', 'target' => 'organization'])
        ->assertSessionHasErrors('organization');

    expect($notice->fresh()->push_sent_at)->toBeNull();
});

/**
 * Toutes les routes du module.
 *
 * @return array<string, array{0: string, 1: string}> nom => [méthode, adresse]
 */
function noticeRoutes(Notice $notice): array
{
    return [
        'index' => ['get', route('admin.notices.index')],
        'create' => ['get', route('admin.notices.create')],
        'store' => ['post', route('admin.notices.store')],
        'show' => ['get', route('admin.notices.show', $notice)],
        'edit' => ['get', route('admin.notices.edit', $notice)],
        'update' => ['put', route('admin.notices.update', $notice)],
        'publish' => ['post', route('admin.notices.publish', $notice)],
        'unpublish' => ['post', route('admin.notices.unpublish', $notice)],
        'destroy' => ['delete', route('admin.notices.destroy', $notice)],
        'push' => ['post', route('admin.notices.push', $notice)],
    ];
}

test('un agent BSC reçoit un refus sur chaque route et un invité va à la connexion', function () {
    $notice = Notice::factory()->unpublished()->create(['title_fr' => 'Titre']);
    $routes = noticeRoutes($notice);

    foreach ($routes as [$method, $url]) {
        $this->{$method}($url, noticeForm(['title_fr' => 'Pirate', 'target' => 'all']))->assertRedirect(route('admin.login'));
    }

    $this->actingAs(confirmedAgent(StaffRole::BscOfficer));

    foreach ($routes as $name => [$method, $url]) {
        expect($this->{$method}($url, noticeForm(['title_fr' => 'Pirate', 'target' => 'all']))->status())->toBe(403, $name);
    }

    expect($notice->fresh())->title_fr->toBe('Titre')->is_published->toBeFalse()->trashed()->toBeFalse()
        ->and(Notice::query()->count())->toBe(1);
});
