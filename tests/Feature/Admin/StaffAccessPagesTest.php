<?php

use App\Enums\ActivityChannel;
use App\Enums\StaffRole;
use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\Staff\StaffPasswordResetLink;
use App\Notifications\Staff\StaffTwoFactorReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Notification::fake();
});

/** Connecte un super administrateur dont le mot de passe vient d'être confirmé. */
function actingAsSuperAdmin(bool $passwordConfirmed = true): User
{
    $admin = confirmedAgent(StaffRole::SuperAdmin);
    test()->actingAs($admin)->withSession($passwordConfirmed ? ['auth.password_confirmed_at' => time()] : []);

    return $admin;
}

dataset('réinitialisations', [
    'mot de passe' => ['password-reset', 'staff.password_reset_sent', StaffPasswordResetLink::class],
    'double authentification' => ['two-factor-reset', 'staff.two_factor_reset', StaffTwoFactorReset::class],
]);

test('la liste montre les agents, jamais un chargeur', function () {
    $admin = actingAsSuperAdmin();
    $agent = confirmedAgent(StaffRole::Support, StaffRole::Finance);
    $agent->forceFill(['is_active' => false, 'two_factor_confirmed_at' => null])->save();
    $shipper = User::factory()->inOrganization()->create(['name' => 'Chargeur Invisible']);

    $this->get('/admin/agents')->assertOk()
        ->assertSee([$admin->email, $agent->email])
        ->assertSee([StaffRole::Support->label(), StaffRole::Finance->label()])
        ->assertSee(['Désactivé', 'À confirmer'])
        ->assertDontSee($shipper->email)->assertDontSee('Chargeur Invisible');
    $this->get('/admin/agents?q='.urlencode($shipper->email))->assertOk()
        ->assertDontSee('Chargeur Invisible')->assertSee('Aucun agent ne correspond');
});

test('la liste se filtre', function (string $query, array $expected) {
    actingAsSuperAdmin();
    User::factory()->staff(StaffRole::Support)->create(['name' => 'Awa Test', 'email' => 'awa_t@example.com']);
    confirmedAgent(StaffRole::Finance)->forceFill(['name' => 'Koffi Test', 'email' => 'koffixt@example.com', 'is_active' => false])->save();

    $html = $this->get('/admin/agents?'.$query)->assertOk()->getContent();
    $found = array_values(array_filter(['Awa Test', 'Koffi Test'], fn (string $name) => str_contains($html, $name)));
    expect($found)->toBe($expected);
})->with([
    'nom' => ['q=awa', ['Awa Test']],
    'e-mail' => ['q=koffixt%40example', ['Koffi Test']],
    'caractère spécial pris à la lettre' => ['q=_t%40', ['Awa Test']],
    'pourcentage pris à la lettre' => ['q=%25', []],
    'rôle' => ['role=finance', ['Koffi Test']],
    'compte actif' => ['compte=actif', ['Awa Test']],
    'compte désactivé' => ['compte=inactif', ['Koffi Test']],
    'sans double authentification' => ['double=none', ['Awa Test']],
    'avec double authentification' => ['double=active', ['Koffi Test']],
    'valeurs inconnues' => ['q[]=x&role[]=x&double=x&compte[]=x&tri=password', ['Awa Test', 'Koffi Test']],
]);

test('les pages et les actions sont réservées au super administrateur', function (Closure $user, int $status) {
    $agent = confirmedAgent(StaffRole::Support);
    $before = $agent->fresh()->getAttributes();
    $this->actingAs($user())->withSession(['auth.password_confirmed_at' => time()]);

    foreach ([route('admin.staff.index'), route('admin.staff.show', $agent)] as $url) {
        $this->get($url)->assertStatus($status);
    }
    foreach (['password-reset', 'two-factor-reset'] as $route) {
        $this->post(route("admin.staff.$route", $agent), ['reason' => 'Motif'])->assertStatus($status);
    }

    expect($agent->fresh()->getAttributes())->toBe($before)->and(ActivityLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    ...collect(StaffRole::cases())->reject(fn ($role) => $role === StaffRole::SuperAdmin)
        ->mapWithKeys(fn ($role) => [$role->value => [fn () => confirmedAgent($role), 403]])->all(),
    'agent sans rôle' => [fn () => confirmedAgent(), 403],
    'chargeur' => [fn () => User::factory()->inOrganization()->create(), 403],
    'super administrateur sans double authentification' => [fn () => User::factory()->staff(StaffRole::SuperAdmin)->create(), 302],
]);

test('un invité est renvoyé à la connexion des agents', function () {
    $agent = confirmedAgent();
    $this->get('/admin/agents')->assertRedirect(route('admin.login'));
    $this->post(route('admin.staff.password-reset', $agent), ['reason' => 'Motif'])->assertRedirect(route('admin.login'));
});

test('un compte chargeur est introuvable par son adresse', function () {
    actingAsSuperAdmin();
    $shipper = User::factory()->inOrganization()->create();

    foreach ([$shipper->uuid, (string) Str::uuid(), $shipper->id, 'x'] as $key) {
        $this->get('/admin/agents/'.$key)->assertNotFound();
        $this->post("/admin/agents/$key/mot-de-passe", ['reason' => 'Motif'])->assertNotFound();
        $this->post("/admin/agents/$key/double-authentification", ['reason' => 'Motif'])->assertNotFound();
    }
    expect(ActivityLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('la fiche propose les deux actions et annonce leurs effets', function () {
    actingAsSuperAdmin();
    $agent = confirmedAgent(StaffRole::Support);

    $this->get(route('admin.staff.show', $agent))->assertOk()
        ->assertSeeHtml('data-dialog-open="action-password-reset"')->assertSeeHtml('data-dialog-open="action-two-factor-reset"')
        ->assertSee('L’ancien mot de passe reste valable jusqu’au choix du nouveau.')
        ->assertSee('toutes ses sessions sont fermées')
        ->assertSee('non communiqué à l’agent')->assertDontSee('communiqué au chargeur');
});

test('une réinitialisation est exécutée, journalisée et affichée', function (string $route, string $event, string $notification) {
    $admin = actingAsSuperAdmin();
    $agent = confirmedAgent(StaffRole::Support);
    $page = route('admin.staff.show', $agent);

    $this->from($page)->post(route("admin.staff.$route", $agent), ['reason' => 'Téléphone <b>perdu</b>'])
        ->assertRedirect($page)->assertSessionHas('success');

    $log = ActivityLog::query()->sole();
    expect($log->action)->toBe($event)->and($log->user_id)->toBe($admin->id)
        ->and($log->subject_id)->toBe($agent->id)->and($log->channel)->toBe(ActivityChannel::Admin)
        ->and($agent->fresh()->two_factor_secret === null)->toBe($route === 'two-factor-reset');
    Notification::assertSentToTimes($agent, $notification, 1);

    $this->get($page)->assertOk()->assertSee('Motif : Téléphone <b>perdu</b>')->assertSee('Par '.$admin->name);
})->with('réinitialisations');

test('le motif est obligatoire et la modale se rouvre', function (string $route, string $event, string $notification, string $reason) {
    actingAsSuperAdmin();
    $agent = confirmedAgent(StaffRole::Support);
    $page = route('admin.staff.show', $agent);

    $this->from($page)->post(route("admin.staff.$route", $agent), ['_action' => $route, 'reason' => $reason])
        ->assertRedirect($page);
    expect($this->get($page)->assertSee(trim($reason) === '' ? 'Le champ motif est obligatoire.' : '2000')->getContent())->toMatch('/<dialog id="action-'.$route.'"[^>]*data-dialog-auto/')
        ->and(ActivityLog::query()->count())->toBe(0)->and($agent->fresh()->two_factor_secret)->not->toBeNull();
    Notification::assertNothingSent();
})->with('réinitialisations')->with(['vide' => '', 'espaces' => '   ', 'trop long' => str_repeat('a', 2001)]);

test('un super administrateur ne réinitialise pas ses propres accès', function (string $route) {
    $admin = actingAsSuperAdmin();
    $before = $admin->fresh()->getAttributes();
    $page = route('admin.staff.show', $admin);

    $this->get($page)->assertOk()->assertSee('demandez à un autre super administrateur')->assertDontSeeHtml('data-dialog-open="action-');
    $this->post(route("admin.staff.$route", $admin), ['reason' => 'Motif'])->assertRedirect($page)
        ->assertSessionHas('error', __('domain.staff_own_account'))->assertSessionMissing('success');

    expect($admin->fresh()->getAttributes())->toBe($before)->and(ActivityLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with('réinitialisations');

test('sans double authentification, seule l’action sur le mot de passe est proposée', function () {
    actingAsSuperAdmin();
    $agent = User::factory()->staff(StaffRole::Support)->create();
    $page = route('admin.staff.show', $agent);

    $this->get($page)->assertOk()->assertSee('Non activée')->assertSee(__('domain.staff_two_factor_absent'))
        ->assertSeeHtml('data-dialog-open="action-password-reset"')->assertDontSee('action-two-factor-reset');
    $this->post(route('admin.staff.two-factor-reset', $agent), ['reason' => 'Motif'])->assertRedirect($page)
        ->assertSessionHas('error', __('domain.staff_two_factor_absent'));
    expect(ActivityLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('la confirmation du mot de passe ramène à la fiche sans lancer l’action', function (string $route, string $event) {
    actingAsSuperAdmin(passwordConfirmed: false);
    $agent = confirmedAgent(StaffRole::Support);
    $page = route('admin.staff.show', $agent);

    // Sans en-tête Referer, et une autre page vue entre-temps.
    $this->get($page);
    $this->get('/admin');
    $this->post(route("admin.staff.$route", $agent), ['reason' => 'Motif'])->assertRedirect(route('password.confirm'));
    $this->get(route('password.confirm'))->assertOk();
    $this->post(route('password.confirm.store'), ['password' => 'faux'])->assertSessionHasErrors('password');
    $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect($page.'?interrompu=1');
    $this->get($page.'?interrompu=1')->assertOk()->assertSee('La demande précédente n’a pas été envoyée');

    expect(ActivityLog::query()->count())->toBe(0)->and($agent->fresh()->two_factor_secret)->not->toBeNull();
    Notification::assertNothingSent();

    $this->post(route("admin.staff.$route", $agent), ['reason' => 'Motif'])->assertRedirect($page)->assertSessionHas('success');
    expect(ActivityLog::query()->sole()->action)->toBe($event);
})->with('réinitialisations');

test('une confirmation trop ancienne est redemandée', function () {
    actingAsSuperAdmin();
    $agent = confirmedAgent(StaffRole::Support);
    $this->withSession(['auth.password_confirmed_at' => time() - config('auth.password_timeout') - 1]);

    $this->post(route('admin.staff.password-reset', $agent), ['reason' => 'Motif'])->assertRedirect(route('password.confirm'));
    Notification::assertNothingSent();
});

test('la fiche liste les événements d’accès de cet agent, sans secret', function () {
    actingAsSuperAdmin();
    $agent = confirmedAgent(StaffRole::Support);
    $other = confirmedAgent(StaffRole::Support);
    $secret = Fortify::currentEncrypter()->decrypt($agent->two_factor_secret);

    foreach (['auth.two_factor_enabled', 'auth.recovery_codes_regenerated', 'auth.recovery_code_used'] as $action) {
        $agent->logActivity($action, by: $agent);
    }
    $agent->logActivity('staff.two_factor_reset', ['reason' => 'Motif du serveur', 'autre' => 'valeur-cachee']);
    ActivityLog::query()->latest('id')->first()->forceFill(['user_id' => null, 'channel' => ActivityChannel::System])->save();
    $agent->logActivity('auth.login', ['reason' => 'hors liste'], $agent);
    $other->logActivity('staff.password_reset_sent', ['reason' => 'Motif d’un autre agent'], $other);

    $this->get(route('admin.staff.show', $agent))->assertOk()
        ->assertSeeInOrder(['Historique', 'Double authentification réinitialisée', 'une commande sur le serveur', 'Motif du serveur',
            'Code de secours utilisé', 'Codes de secours renouvelés', 'Double authentification activée', 'Par '.$agent->name])
        ->assertDontSee('hors liste')->assertDontSee('Motif d’un autre agent')->assertDontSee('valeur-cachee')
        ->assertDontSee($secret)->assertDontSee('secours-un')->assertDontSee($agent->two_factor_secret)->assertDontSee($agent->password)
        ->assertDontSee('staff.two_factor_reset');
});

test('la liste ne fait pas une requête par agent', function () {
    actingAsSuperAdmin();
    $this->get('/admin/agents');
    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/admin/agents')->assertOk();

        return count(DB::getQueryLog());
    };

    $before = $count();
    User::factory()->count(5)->staff(StaffRole::Support)->create();
    expect($count())->toBe($before);
});
