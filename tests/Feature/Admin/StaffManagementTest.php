<?php

use App\Actions\Staff\UpdateStaffMember;
use App\Enums\StaffRole;
use App\Enums\TicketStatus;
use App\Models\ActivityLog;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Staff\StaffActivationLink;
use App\Notifications\Staff\StaffDeactivated;
use App\Notifications\Staff\StaffRolesChanged;
use App\Support\Admin\StaffAccessEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Notification::fake();
});

/** Super administrateur connecté, mot de passe confirmé ou non. */
function staffManager(bool $passwordConfirmed = true): User
{
    $admin = confirmedAgent(StaffRole::SuperAdmin);
    test()->actingAs($admin)->withSession($passwordConfirmed ? ['auth.password_confirmed_at' => time()] : []);

    return $admin;
}

function awaitingAgent(StaffRole ...$roles): User
{
    return User::factory()->unverified()->staff(...$roles)->create();
}

/** @return list<string> rôles enregistrés */
function rolesOf(User $agent): array
{
    return $agent->staffRoles()->get()->map->role->map->value->sort()->values()->all();
}

/** @return array<string, array{string, string, array<string, mixed>}> */
function staffWrites(User $agent): array
{
    return [
        'création' => ['post', route('admin.staff.store'), ['name' => 'Nouveau', 'email' => 'nouveau@example.com', 'roles' => ['support']]],
        'modification' => ['put', route('admin.staff.update', $agent), ['name' => 'Autre', 'roles' => ['finance'], 'fingerprint' => $agent->staffFingerprint()]],
        'lien' => ['post', route('admin.staff.activation-link', $agent), []],
        'désactivation' => ['post', route('admin.staff.deactivate', $agent), ['reason' => 'Motif']],
        'réactivation' => ['post', route('admin.staff.reactivate', $agent), ['reason' => 'Motif']],
    ];
}

test('la liste distingue les comptes en attente, actifs et désactivés', function (string $state, string $expected) {
    staffManager();
    confirmedAgent(StaffRole::Support)->forceFill(['name' => 'Agent actif'])->save();
    awaitingAgent()->forceFill(['name' => 'Agent attendu'])->save();
    awaitingAgent()->forceFill(['name' => 'Agent fermé', 'is_active' => false])->save();

    $html = $this->get('/admin/agents?compte='.$state)->assertOk()->assertSee(route('admin.staff.create'))->getContent();
    expect(array_values(array_filter(['Agent actif', 'Agent attendu', 'Agent fermé'], fn ($name) => str_contains($html, $name))))->toBe([$expected]);
})->with([['actif', 'Agent actif'], ['attente', 'Agent attendu'], ['inactif', 'Agent fermé']]);

test('seul un super administrateur gère les comptes', function (?StaffRole $role) {
    $agent = awaitingAgent(StaffRole::Support);
    $this->actingAs($role ? confirmedAgent($role) : User::factory()->inOrganization()->create())->withSession(['auth.password_confirmed_at' => time()]);

    $this->get(route('admin.staff.create'))->assertForbidden();
    $this->get(route('admin.staff.edit', $agent))->assertForbidden();
    foreach (staffWrites($agent) as [$method, $url, $data]) {
        $this->$method($url, $data)->assertForbidden();
    }
    expect(ActivityLog::query()->count())->toBe(0)->and(User::query()->count())->toBe(2)->and(rolesOf($agent))->toBe(['support']);
    Notification::assertNothingSent();
})->with([...collect(StaffRole::cases())->reject(fn ($role) => $role === StaffRole::SuperAdmin)->mapWithKeys(fn ($role) => [$role->value => [$role]])->all(), 'chargeur' => [null]]);

test('un agent est créé et reçoit son lien, jamais montré', function () {
    config(['portail.auth.staff_activation_ttl_hours' => 7]);
    $admin = staffManager();
    $this->get(route('admin.staff.create'))->assertOk()->assertSee('valable 7 heures')->assertSee(['Comptes et structures', 'BSC']);

    $response = $this->post(route('admin.staff.store'), ['name' => 'Awa Exemple', 'email' => 'Awa@Example.com', 'phone' => '', 'roles' => ['support', 'finance']]);
    $agent = User::query()->where('email', 'awa@example.com')->sole();
    $response->assertRedirect(route('admin.staff.show', $agent))->assertSessionHas('success', fn ($text) => str_contains($text, '7 heures') && str_contains($text, 'awa@example.com'));
    expect($agent->isAwaitingActivation())->toBeTrue()->and(rolesOf($agent))->toBe(['finance', 'support'])->and($agent->phone)->toBeNull();

    $token = null;
    Notification::assertSentTo($agent, StaffActivationLink::class, function ($notification) use (&$token) {
        $token = $notification->token;

        return true;
    });
    $this->get(route('admin.staff.show', $agent))->assertOk()
        ->assertSee(['En attente d’activation', 'Compte créé', 'Rôles : '.StaffRole::Support->label().', '.StaffRole::Finance->label(), 'Par '.$admin->name, '7 heures'])
        ->assertSeeHtml('data-dialog-open="action-activation-link"')->assertDontSeeHtml('data-dialog-open="action-password-reset"')
        ->assertDontSee($token);
});

test('une création incorrecte garde la saisie et dit quoi corriger', function (array $change, string $message) {
    staffManager();
    User::factory()->create(['email' => 'pris@example.com']);
    $data = array_filter([...['name' => 'Awa Exemple', 'email' => 'awa@example.com', 'roles' => ['support']], ...$change], fn ($value) => $value !== null);

    $this->from(route('admin.staff.create'))->post(route('admin.staff.store'), $data)
        ->assertRedirect(route('admin.staff.create'));
    $html = $this->get(route('admin.staff.create'))->assertSee($message)->getContent();
    expect(preg_match('/value="support"\s+checked/', $html))->toBe(($data['roles'] ?? []) === ['support'] ? 1 : 0)
        ->and(User::query()->count())->toBe(2);
    Notification::assertNothingSent();
})->with([
    'nom absent' => [['name' => ''], 'Le champ nom est obligatoire.'],
    'adresse prise' => [['email' => 'PRIS@example.com'], 'Cette adresse a déjà un compte'],
    'téléphone' => [['phone' => 'abc'], 'Le format du champ téléphone'],
    'aucun rôle' => [['roles' => null], 'Le champ rôles est obligatoire.'],
    'rôle inconnu' => [['roles' => ['roi']], 'n’est pas valide'],
]);

test('un agent est modifié, sans son e-mail', function () {
    staffManager();
    $agent = confirmedAgent(StaffRole::Support, StaffRole::Finance);
    $this->get(route('admin.staff.edit', $agent))->assertOk()->assertSee('L’adresse ne peut pas être modifiée')->assertDontSeeHtml('name="email"');

    $data = ['name' => 'Nom Corrigé', 'phone' => '+225 01 02 03 04 05', 'email' => 'autre@example.com', 'roles' => ['support', 'editor'], 'fingerprint' => $agent->staffFingerprint()];
    $this->put(route('admin.staff.update', $agent), $data)->assertRedirect(route('admin.staff.show', $agent))->assertSessionHas('success');
    expect($agent->fresh())->name->toBe('Nom Corrigé')->email->toBe($agent->email)->and(rolesOf($agent))->toBe(['editor', 'support']);
    Notification::assertSentToTimes($agent, StaffRolesChanged::class, 1);
    $this->get(route('admin.staff.show', $agent))->assertSee([
        'Rôles ajoutés : '.StaffRole::Editor->label(), 'Rôles retirés : '.StaffRole::Finance->label(), 'Champs modifiés : nom, téléphone',
    ]);

    $data['fingerprint'] = $agent->fresh()->staffFingerprint();
    $this->put(route('admin.staff.update', $agent), $data)->assertSessionHas('info')->assertSessionMissing('success');
    expect(ActivityLog::query()->count())->toBe(2);
});

test('un envoi fait depuis une fiche périmée est refusé, même après une erreur de saisie ou la confirmation du mot de passe', function (string $path) {
    staffManager();
    $agent = confirmedAgent(StaffRole::Support, StaffRole::Finance);
    $edit = route('admin.staff.edit', $agent);
    $shown = fn (string $html) => preg_match('/name="fingerprint" value="(\w+)"/', $html, $found) ? $found[1] : null;
    $data = ['name' => 'Saisie Périmée', 'roles' => ['support', 'finance'], 'fingerprint' => $shown($this->get($edit)->getContent())];

    $other = confirmedAgent(StaffRole::SuperAdmin);
    app(UpdateStaffMember::class)->handle($agent->fresh(), $other, ['name' => $agent->name, 'roles' => ['support']]);

    if ($path === 'erreur de saisie') {
        $this->from($edit)->put(route('admin.staff.update', $agent), ['name' => ''] + $data)->assertSessionHasErrors('name');
        $data['fingerprint'] = $shown($this->get($edit)->getContent());
    } elseif ($path === 'mot de passe') {
        $this->withSession(['auth.password_confirmed_at' => 0])->put(route('admin.staff.update', $agent), $data)->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $data['fingerprint'] = $shown($this->get($edit.'?interrompu=1')->assertSee('Saisie Périmée')->getContent());
    }

    $this->put(route('admin.staff.update', $agent), $data)->assertRedirect($edit)->assertSessionHas('error', __('domain.staff_outdated'));
    expect(rolesOf($agent))->toBe(['support'])->and($agent->fresh()->name)->toBe($agent->name);

    // La fiche à jour s'affiche, et un nouvel envoi passe.
    $html = $this->get($edit)->assertSee(__('domain.staff_outdated'))->assertDontSee('Saisie Périmée')->getContent();
    expect($html)->not->toMatch('/value="finance"\s+checked/');
    $this->put(route('admin.staff.update', $agent), ['fingerprint' => $shown($html)] + $data)->assertSessionHas('success');
})->with(['direct', 'erreur de saisie', 'mot de passe']);

test('une modification sans empreinte est refusée', function () {
    staffManager();
    $agent = confirmedAgent(StaffRole::Support);

    $this->put(route('admin.staff.update', $agent), ['name' => 'X', 'roles' => ['finance']])->assertSessionHasErrors('fingerprint');
    expect(rolesOf($agent))->toBe(['support']);
});

test('un super administrateur garde son rôle et son compte', function () {
    $admin = staffManager();
    $page = route('admin.staff.show', $admin);

    expect($this->get(route('admin.staff.edit', $admin))->assertOk()->assertSee(__('domain.staff_own_super_admin'))->getContent())
        ->toMatch('/<input type="hidden" name="roles\[\]" value="super_admin">/')->toMatch('/value="super_admin"\s+checked\s+disabled/');
    $this->from(route('admin.staff.edit', $admin))->put(route('admin.staff.update', $admin), ['name' => 'X', 'roles' => ['support'], 'fingerprint' => $admin->staffFingerprint()])
        ->assertRedirect(route('admin.staff.edit', $admin))->assertSessionHasErrors(['roles' => __('domain.staff_own_super_admin')]);

    $this->get($page)->assertSee(__('domain.staff_own_deactivation'))->assertDontSee('action-deactivate');
    $this->post(route('admin.staff.deactivate', $admin), ['reason' => 'Motif'])->assertRedirect($page)->assertSessionHas('error', __('domain.staff_own_deactivation'));
    expect($admin->fresh()->is_active)->toBeTrue()->and(rolesOf($admin))->toBe(['super_admin'])->and(ActivityLog::query()->count())->toBe(0);
});

test('une désactivation annonce les dossiers ouverts, puis le compte se réactive', function () {
    staffManager();
    $agent = confirmedAgent(StaffRole::Support);
    $page = route('admin.staff.show', $agent);
    Ticket::factory()->count(2)->create()->each(fn ($ticket) => $ticket->forceFill(['assigned_to' => $agent->id, 'status' => TicketStatus::InProgress])->save());

    $this->get($page)->assertSee('2 dossiers ouverts sont confiés à '.$agent->name.' (BSC : 0, demandes de terrain : 0, tickets d’assistance : 2).')->assertDontSee('action-reactivate');
    $this->post(route('admin.staff.deactivate', $agent), ['reason' => 'Départ du service'])->assertRedirect($page)->assertSessionHas('success');
    expect($agent->fresh()->is_active)->toBeFalse();
    Notification::assertSentToTimes($agent, StaffDeactivated::class, 1);

    $this->get($page)->assertSee(['Compte désactivé', 'Motif : Départ du service', 'Aucun e-mail n’est envoyé', __('domain.staff_disabled')])
        ->assertSeeHtml('data-dialog-open="action-reactivate"')->assertDontSee('action-deactivate')->assertDontSee('action-password-reset');
    $this->post(route('admin.staff.deactivate', $agent), ['reason' => 'Encore'])->assertSessionHas('error', __('domain.staff_already_disabled'));

    $this->post(route('admin.staff.reactivate', $agent), ['reason' => 'Retour'])->assertRedirect($page)
        ->assertSessionHas('success', fn ($text) => str_contains($text, 'Aucun e-mail'));
    expect($agent->fresh()->is_active)->toBeTrue();
    Notification::assertCount(1);
    $this->get($page)->assertSee(['Compte réactivé', 'Motif : Retour']);
});

test('sans motif, rien ne change et la modale se rouvre', function (string $action, bool $active) {
    staffManager();
    $agent = confirmedAgent(StaffRole::Support);
    $agent->forceFill(['is_active' => $active])->save();
    $page = route('admin.staff.show', $agent);

    $this->from($page)->post(route("admin.staff.$action", $agent), ['_action' => $action, 'reason' => ' '])->assertRedirect($page);
    expect($this->get($page)->assertSee('Le champ motif est obligatoire.')->getContent())->toMatch('/<dialog id="action-'.$action.'"[^>]*data-dialog-auto/')
        ->and($agent->fresh()->is_active)->toBe($active)->and(ActivityLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([['deactivate', true], ['reactivate', false]]);

test('le lien d’activation se renvoie seulement à un agent en attente', function () {
    staffManager();
    $agent = awaitingAgent(StaffRole::Support);
    $page = route('admin.staff.show', $agent);

    $this->post(route('admin.staff.activation-link', $agent))->assertRedirect($page)->assertSessionHas('success');
    Notification::assertSentToTimes($agent, StaffActivationLink::class, 1);
    $this->get($page)->assertSee('Lien d’activation renvoyé');

    $agent->markEmailAsVerified();
    $this->post(route('admin.staff.activation-link', $agent))->assertRedirect($page)->assertSessionHas('error', __('domain.staff_already_activated'));
    Notification::assertSentToTimes($agent, StaffActivationLink::class, 1);
});

test('toute écriture demande la confirmation du mot de passe et ne fait rien avant', function () {
    staffManager(passwordConfirmed: false);
    $agent = awaitingAgent(StaffRole::Support);
    $targets = ['création' => route('admin.staff.create'), 'modification' => route('admin.staff.edit', $agent)];

    foreach (staffWrites($agent) as $name => [$method, $url, $data]) {
        $this->$method($url, $data)->assertRedirect(route('password.confirm'))->assertSessionMissing('success')
            ->assertSessionHas('url.intended', ($targets[$name] ?? route('admin.staff.show', $agent)).'?interrompu=1');
    }
    $this->get(route('admin.staff.create'))->assertRedirect(route('password.confirm'));
    expect(ActivityLog::query()->count())->toBe(0)->and(User::query()->count())->toBe(2)->and($agent->fresh()->name)->toBe($agent->name);
    Notification::assertNothingSent();
});

test('après la confirmation, la saisie est retrouvée une seule fois', function (bool $creation) {
    staffManager(passwordConfirmed: false);
    $agent = confirmedAgent(StaffRole::Support);
    $form = $creation ? route('admin.staff.create') : route('admin.staff.edit', $agent);
    $data = ['name' => 'Saisie Gardée', 'email' => 'gardee@example.com', 'roles' => ['finance']];

    $creation ? $this->post(route('admin.staff.store'), $data) : $this->put(route('admin.staff.update', $agent), $data);
    $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect($form.'?interrompu=1');
    $html = $this->get($form.'?interrompu=1')->assertOk()->assertSee($creation ? 'Le compte n’a pas été créé' : 'Rien n’a été modifié')->assertSee('Saisie Gardée')->getContent();
    expect($html)->toMatch('/value="finance"\s+checked/')->not->toMatch('/value="support"\s+checked/');

    $this->get($form)->assertOk()->assertDontSee('Saisie Gardée')->assertDontSee('mot de passe devait');
})->with(['création' => true, 'modification' => false]);

test('un compte chargeur ne peut pas être géré ici', function () {
    staffManager();
    $shipper = User::factory()->inOrganization()->create();

    $this->get(route('admin.staff.edit', $shipper))->assertNotFound();
    foreach (collect(staffWrites($shipper))->except('création') as [$method, $url, $data]) {
        $this->$method($url, $data)->assertNotFound();
    }
    expect($shipper->fresh()->is_active)->toBeTrue();
});

test('l’historique ne rend que les valeurs attendues', function () {
    expect(StaffAccessEvent::Updated->details(['fields' => ['phone', 'password', ['x']], 'autre' => 'caché']))->toBe(['Champs modifiés : téléphone'])
        ->and(StaffAccessEvent::RolesChanged->details(['added' => ['inconnu'], 'removed' => ['support']]))->toBe(['Rôles retirés : '.StaffRole::Support->label()])
        ->and(StaffAccessEvent::ActivationLinkSent->details(null))->toBe([]);
});

test('aucune page de l’administration n’appelle un serveur externe', function () {
    $external = '~(?:src|href|action)="(?:https?:)?//(?!'.preg_quote(parse_url(url('/'), PHP_URL_HOST), '~').'[:/"])~i';
    expect($this->get('/admin/connexion')->assertOk()->getContent())->not->toMatch($external);

    staffManager();
    foreach ([route('admin.dashboard'), route('admin.staff.index'), route('admin.staff.create'), route('password.confirm')] as $url) {
        expect($this->get($url)->assertOk()->getContent())->not->toMatch($external);
    }
});
