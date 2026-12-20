<?php

use App\Actions\Bsc\AssignBscRequest;
use App\Actions\Bsc\ValidateBscRequest;
use App\Actions\Staff\CreateStaffMember;
use App\Actions\Staff\DeactivateStaffMember;
use App\Actions\Staff\ReactivateStaffMember;
use App\Actions\Staff\SendStaffActivationLink;
use App\Actions\Staff\SendStaffPasswordReset;
use App\Actions\Staff\UpdateStaffMember;
use App\Enums\BscFeeDecision;
use App\Enums\BscStatus;
use App\Enums\FieldRequestStatus;
use App\Enums\StaffRole;
use App\Enums\TicketStatus;
use App\Models\ActivityLog;
use App\Models\FieldRequest;
use App\Models\Organization;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Account\ResetPasswordLink;
use App\Notifications\Staff\StaffActivationLink;
use App\Notifications\Staff\StaffDeactivated;
use App\Notifications\Staff\StaffPasswordResetLink;
use App\Notifications\Staff\StaffRolesChanged;
use App\Support\Staff\AssignedFiles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['app.url' => 'http://localhost', 'session.driver' => 'database']);
    Notification::fake();
    $this->admin = confirmedAgent(StaffRole::SuperAdmin);
});

/** @return array<string, mixed> */
function staffInput(array $data = []): array
{
    return ['name' => 'Awa Test', 'email' => 'awa@example.com', 'phone' => '+225 01 02 03 04 05', 'roles' => ['bsc_officer', 'support'], ...$data];
}

function createStaff(array $data = []): User
{
    return app(CreateStaffMember::class)->handle(test()->admin, staffInput($data));
}

function activationToken(User $agent): string
{
    return Notification::sent($agent, StaffActivationLink::class)->last()->token;
}

function choosePassword(User $agent, string $token, string $password = 'nouveau2026x'): TestResponse
{
    return test()->post('/reinitialiser-mot-de-passe', [
        'token' => $token, 'email' => $agent->email, 'password' => $password, 'password_confirmation' => $password,
    ]);
}

/** @return array<string, list<string>>|null erreurs de validation */
function staffErrors(Closure $action): ?array
{
    try {
        $action();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return null;
}

test('un agent créé reçoit un lien, choisit son mot de passe et doit activer la double authentification', function () {
    $agent = createStaff(['email' => 'Awa@Example.com']);

    expect($agent->fresh())->type->value->toBe('staff')->email->toBe('awa@example.com')->name->toBe('Awa Test')->is_active->toBeTrue()
        ->and($agent->isAwaitingActivation())->toBeTrue()
        ->and($agent->staffRoles()->pluck('role')->map->value->all())->toBe(['bsc_officer', 'support'])
        ->and(ActivityLog::query()->sole()->only('action', 'user_id', 'changes'))
        ->toBe(['action' => 'staff.created', 'user_id' => $this->admin->id, 'changes' => ['roles' => ['bsc_officer', 'support']]]);
    Notification::assertSentToTimes($agent, StaffActivationLink::class, 1);

    $token = activationToken($agent);
    choosePassword($agent, $token, 'abcdefgh1')->assertSessionHasErrors('password');
    choosePassword($agent, $token)->assertRedirect('/admin/connexion')->assertSessionHas('success');
    expect($agent->fresh()->isAwaitingActivation())->toBeFalse()->and(Hash::check('nouveau2026x', $agent->fresh()->password))->toBeTrue();
    choosePassword($agent, $token, 'encore2026xx')->assertSessionHasErrors('email');

    $this->post('/admin/connexion', ['email' => $agent->email, 'password' => 'nouveau2026x'])->assertRedirect('/admin');
    $this->get('/admin')->assertRedirect(route('admin.two-factor.setup'));
});

test('le lien d’activation expire ; renvoyé, il remplace le précédent, jusqu’au choix du mot de passe', function () {
    $agent = createStaff();
    $first = activationToken($agent);
    app(SendStaffActivationLink::class)->handle($agent, $this->admin);
    $second = activationToken($agent);

    choosePassword($agent, $first)->assertSessionHasErrors('email');
    $this->travel(config('auth.passwords.users.expire') + 1)->minutes();
    choosePassword($agent, $second)->assertSessionHasErrors('email');

    app(SendStaffActivationLink::class)->handle($agent, $this->admin);
    choosePassword($agent, activationToken($agent))->assertRedirect('/admin/connexion');

    $agent->refresh();
    expect(fn () => app(SendStaffActivationLink::class)->handle($agent, $this->admin))
        ->toThrow(AuthorizationException::class, __('domain.staff_already_activated'))
        ->and(ActivityLog::query()->where('action', 'staff.activation_link_sent')->count())->toBe(2)
        ->and($this->admin->can('sendPasswordReset', $agent))->toBeTrue();
});

test('un agent en attente d’activation reçoit son lien d’activation, pas un lien de nouveau mot de passe', function () {
    expect(Gate::forUser($this->admin)->inspect('sendPasswordReset', createStaff())->message())->toBe(__('domain.staff_awaiting_activation'));
});

test('une adresse déjà utilisée est refusée, agent ou chargeur', function (Closure $existing) {
    $existing();
    $count = User::query()->count();

    expect(staffErrors(fn () => createStaff(['email' => 'Pris@example.com'])))->toBe(['email' => [__('domain.staff_email_taken')]])
        ->and(User::query()->count())->toBe($count)->and(ActivityLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'agent' => [fn () => User::factory()->staff()->create(['email' => 'pris@example.com'])],
    'chargeur' => [fn () => User::factory()->inOrganization()->create(['email' => 'pris@example.com'])],
    'chargeur désactivé' => [fn () => User::factory()->create(['email' => 'pris@example.com', 'is_active' => false])],
]);

test('une adresse prise entre le contrôle et l’enregistrement donne le même message', function () {
    User::creating(function (User $user) {
        if ($user->name === 'Awa Test') {
            DB::table('users')->insert(['uuid' => fake()->uuid(), 'name' => 'x', 'email' => $user->email, 'password' => 'x']);
        }
    });

    expect(staffErrors(fn () => createStaff()))->toBe(['email' => [__('domain.staff_email_taken')]]);
});

test('une saisie incorrecte est refusée, à la création comme à la modification', function (array $data, string $field) {
    $agent = confirmedAgent(StaffRole::Support);

    expect(array_keys(staffErrors(fn () => createStaff($data)) ?? []))->toContain($field)
        ->and(array_keys(staffErrors(fn () => app(UpdateStaffMember::class)->handle($agent, $this->admin, staffInput($data))) ?? []))->toContain($field)
        ->and($agent->staffRoles()->sole()->role)->toBe(StaffRole::Support)
        ->and(ActivityLog::query()->count())->toBe(0);
})->with([
    'sans nom' => [['name' => ' '], 'name'],
    'téléphone' => [['phone' => 'abc'], 'phone'],
    'aucun rôle' => [['roles' => []], 'roles'],
    'rôle inconnu' => [['roles' => ['patron']], 'roles.0'],
    'rôle en tableau' => [['roles' => [['support']]], 'roles.0'],
    'rôle en double' => [['roles' => ['support', 'support']], 'roles.0'],
]);

test('la création demande un e-mail valable', function (mixed $email) {
    expect(staffErrors(fn () => createStaff(['email' => $email])))->toHaveKey('email');
})->with(['vide' => [''], 'faux' => ['awa'], 'tableau' => [['a@example.com']]]);

test('le nom, le téléphone et les rôles se modifient, avec journal sans donnée personnelle et e-mail', function () {
    $agent = confirmedAgent(StaffRole::Support, StaffRole::Finance);
    $update = fn (array $data) => app(UpdateStaffMember::class)->handle($agent, $this->admin, ['name' => 'Nom Secret', 'phone' => '+225 0102030405', ...$data]);

    expect($update(['roles' => ['finance', 'bsc_officer'], 'email' => 'autre@example.com']))->toBeTrue()
        ->and($agent->fresh())->name->toBe('Nom Secret')->phone->toBe('+225 0102030405')->email->not->toBe('autre@example.com')
        ->and($agent->fresh()->hasStaffRole(StaffRole::BscOfficer))->toBeTrue()
        ->and($agent->fresh()->hasStaffRole(StaffRole::Support))->toBeFalse();

    expect(ActivityLog::query()->orderBy('id')->get()->map->only('action', 'changes', 'user_id')->all())->toBe([
        ['action' => 'staff.roles_changed', 'changes' => ['added' => ['bsc_officer'], 'removed' => ['support']], 'user_id' => $this->admin->id],
        ['action' => 'staff.updated', 'changes' => ['fields' => ['name', 'phone']], 'user_id' => $this->admin->id],
    ]);
    Notification::assertSentToTimes($agent, StaffRolesChanged::class, 1);

    expect($update(['roles' => ['bsc_officer', 'finance']]))->toBeFalse()->and(ActivityLog::query()->count())->toBe(2);
    $update(['roles' => ['bsc_officer', 'finance'], 'phone' => null]);
    expect($agent->fresh()->phone)->toBeNull();
    Notification::assertSentToTimes($agent, StaffRolesChanged::class, 1);
});

test('un retrait de rôle vaut dès la requête suivante', function () {
    $agent = confirmedAgent(StaffRole::SuperAdmin);
    $this->actingAs($agent)->get('/admin/agents')->assertOk();

    app(UpdateStaffMember::class)->handle($agent->fresh(), $this->admin, ['name' => 'A', 'roles' => ['support']]);
    $this->actingAs($agent->fresh())->get('/admin/agents')->assertForbidden();
});

test('la désactivation coupe sessions, jetons, lien en attente et connexion en cours, sans rien supprimer', function () {
    $agent = confirmedAgent(StaffRole::Support);
    app(SendStaffPasswordReset::class)->handle($agent, $this->admin, 'Oubli');
    $token = Notification::sent($agent, StaffPasswordResetLink::class)->sole()->token;
    $agent->createToken('A');
    foreach (['agent' => $agent->id, 'admin' => $this->admin->id] as $id => $userId) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'payload' => '', 'last_activity' => time()]);
    }
    $this->post('/admin/connexion', ['email' => $agent->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    $code = app(Google2FA::class)->getCurrentOtp(Fortify::currentEncrypter()->decrypt($agent->two_factor_secret));
    $before = $agent->fresh();

    app(DeactivateStaffMember::class)->handle($agent, $this->admin, '  Départ  ');

    expect($agent->fresh())->is_active->toBeFalse()->password->toBe($before->password)->two_factor_secret->toBe($before->two_factor_secret)
        ->remember_token->not->toBe($before->remember_token)
        ->and($agent->fresh()->staffRoles()->count())->toBe(1)->and($agent->tokens()->count())->toBe(0)
        ->and(DB::table('sessions')->whereNotNull('user_id')->pluck('id')->all())->toBe(['admin'])
        ->and(DB::table('password_reset_tokens')->count())->toBe(0)
        ->and(ActivityLog::query()->latest('id')->first()->only('action', 'changes'))->toBe(['action' => 'staff.deactivated', 'changes' => ['reason' => 'Départ']]);
    Notification::assertSentToTimes($agent, StaffDeactivated::class, 1);

    $this->post('/admin/double-authentification', ['code' => $code])->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
    $this->post('/admin/connexion', ['email' => $agent->email, 'password' => 'password'])->assertSessionHasErrors('email');
    choosePassword($agent, $token)->assertSessionHasErrors('email');
    expect(Hash::check('password', $agent->fresh()->password))->toBeTrue();
});

test('la réactivation rend le compte avec son mot de passe et sa double authentification, sans l’ancien lien', function () {
    $agent = confirmedAgent(StaffRole::Support);
    app(SendStaffPasswordReset::class)->handle($agent, $this->admin, 'Oubli');
    $token = Notification::sent($agent, StaffPasswordResetLink::class)->sole()->token;
    app(DeactivateStaffMember::class)->handle($agent, $this->admin, 'Congé');

    app(ReactivateStaffMember::class)->handle($agent, $this->admin, 'Retour');

    expect($agent->fresh()->is_active)->toBeTrue()
        ->and(ActivityLog::query()->latest('id')->first()->only('action', 'changes'))->toBe(['action' => 'staff.reactivated', 'changes' => ['reason' => 'Retour']]);
    choosePassword($agent, $token)->assertSessionHasErrors('email');
    $this->post('/admin/connexion', ['email' => $agent->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
});

test('le motif est obligatoire et un état déjà atteint est refusé', function () {
    $agent = confirmedAgent(StaffRole::Support);

    foreach (['', '   ', str_repeat('a', 2001)] as $reason) {
        expect(staffErrors(fn () => app(DeactivateStaffMember::class)->handle($agent, $this->admin, $reason)))->toHaveKey('reason');
    }
    expect($agent->fresh()->is_active)->toBeTrue()
        ->and(fn () => app(ReactivateStaffMember::class)->handle($agent, $this->admin, 'x'))->toThrow(AuthorizationException::class, __('domain.staff_already_active'));

    $stale = $agent->fresh();
    app(DeactivateStaffMember::class)->handle($agent, $this->admin, 'x');
    expect(staffErrors(fn () => app(ReactivateStaffMember::class)->handle($agent, $this->admin, ' ')))->toHaveKey('reason')
        ->and(fn () => app(DeactivateStaffMember::class)->handle($stale, $this->admin, 'x'))->toThrow(AuthorizationException::class, __('domain.staff_already_disabled'));
    Notification::assertSentToTimes($agent, StaffDeactivated::class, 1);
});

test('aucun lien de mot de passe pour un agent désactivé', function () {
    $agent = confirmedAgent(StaffRole::Support);
    $pending = createStaff();
    foreach ([$agent, $pending] as $account) {
        app(DeactivateStaffMember::class)->handle($account, $this->admin, 'Départ');
    }
    Notification::fake();

    expect(fn () => app(SendStaffPasswordReset::class)->handle($agent, $this->admin, 'x'))->toThrow(AuthorizationException::class, __('domain.staff_disabled'))
        ->and(fn () => app(SendStaffPasswordReset::class)->handleFromServer($agent, 'x'))->toThrow(AuthorizationException::class, __('domain.staff_disabled'))
        ->and(fn () => app(SendStaffActivationLink::class)->handle($pending, $this->admin))->toThrow(AuthorizationException::class, __('domain.staff_disabled'));

    foreach ([['--password' => true], ['--password' => true, '--two-factor' => true]] as $options) {
        $this->artisan('portail:reset-staff-access', ['email' => $agent->email, '--reason' => 'x', ...$options])
            ->expectsOutputToContain(__('domain.staff_disabled'))->assertFailed();
    }

    expect(DB::table('password_reset_tokens')->count())->toBe(0)->and($agent->fresh()->two_factor_secret)->not->toBeNull();
    Notification::assertNothingSent();
});

test('« mot de passe oublié » répond pareil pour un compte actif, désactivé ou inconnu', function () {
    $active = confirmedAgent(StaffRole::Support);
    $disabled = tap(confirmedAgent(StaffRole::Support), fn (User $user) => $user->forceFill(['is_active' => false])->save());
    $disabledShipper = User::factory()->create(['is_active' => false]);
    $responses = [];

    foreach ([$active->email, $disabled->email, $disabledShipper->email, 'inconnu@example.com'] as $email) {
        $response = $this->from('/mot-de-passe-oublie')->post('/mot-de-passe-oublie', ['email' => $email]);
        $responses[] = [$response->status(), $response->headers->get('Location'), session('success'), session('errors')];
        session()->flush();
    }

    expect(array_unique($responses, SORT_REGULAR))->toHaveCount(1)->and($responses[0][2])->not->toBeNull()
        ->and(DB::table('password_reset_tokens')->pluck('email')->all())->toBe([$active->email]);
    Notification::assertSentTimes(ResetPasswordLink::class, 1);
});

test('personne ne se désactive ni ne se retire le rôle de super administrateur', function () {
    confirmedAgent(StaffRole::SuperAdmin);
    $update = fn (array $roles) => app(UpdateStaffMember::class)->handle($this->admin, $this->admin, ['name' => 'Moi', 'roles' => $roles]);

    expect(fn () => app(DeactivateStaffMember::class)->handle($this->admin, $this->admin, 'x'))->toThrow(AuthorizationException::class, __('domain.staff_own_deactivation'))
        ->and(staffErrors(fn () => $update(['support'])))->toBe(['roles' => [__('domain.staff_own_super_admin')]])
        ->and($this->admin->fresh())->is_active->toBeTrue()->name->not->toBe('Moi')
        ->and($this->admin->fresh()->staffRoles()->sole()->role)->toBe(StaffRole::SuperAdmin)
        ->and(ActivityLog::query()->count())->toBe(0);

    expect($update(['super_admin', 'support']))->toBeTrue()->and($this->admin->fresh()->staffRoles()->count())->toBe(2);
});

test('de deux super administrateurs qui se retirent l’un l’autre, il en reste un', function (string $first, string $second) {
    $remove = fn (string $how, User $agent, User $by) => $how === 'désactiver'
        ? app(DeactivateStaffMember::class)->handle($agent, $by, 'x')
        : app(UpdateStaffMember::class)->handle($agent, $by, ['name' => $agent->name, 'roles' => ['support']]);
    $other = confirmedAgent(StaffRole::SuperAdmin);
    // Instances lues avant la première décision, comme dans deux requêtes simultanées.
    [$staleAdmin, $staleOther] = [User::query()->with('staffRoles')->find($this->admin->id), User::query()->with('staffRoles')->find($other->id)];

    $remove($first, $other, $this->admin);

    // Le contrôle fait avant la transaction laisse passer l'instance en retard : c'est la relecture sous verrou qui refuse.
    expect($staleOther->can('deactivate', $staleAdmin))->toBeTrue()
        ->and(fn () => $remove($second, $staleAdmin, $staleOther))->toThrow(AuthorizationException::class)
        ->and($this->admin->fresh()->hasStaffRole(StaffRole::SuperAdmin))->toBeTrue()
        ->and(ActivityLog::query()->count())->toBe(1);
})->with(['désactiver', 'retirer le rôle'])->with(['désactiver', 'retirer le rôle']);

test('seul un super administrateur à la double authentification confirmée gère les agents', function (Closure $by) {
    $by = $by();
    $agent = confirmedAgent(StaffRole::Support);
    $users = User::query()->count();

    foreach ([
        fn () => app(CreateStaffMember::class)->handle($by, staffInput()),
        fn () => app(CreateStaffMember::class)->handle($by, []), // refusé avant tout message sur la saisie
        fn () => app(UpdateStaffMember::class)->handle($agent, $by, staffInput()),
        fn () => app(DeactivateStaffMember::class)->handle($agent, $by, 'x'),
        fn () => app(ReactivateStaffMember::class)->handle($agent, $by, 'x'),
        fn () => app(SendStaffActivationLink::class)->handle($agent, $by),
    ] as $action) {
        expect($action)->toThrow(AuthorizationException::class);
    }

    expect(User::query()->count())->toBe($users)->and(ActivityLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'autres rôles' => [fn () => confirmedAgent(...array_filter(StaffRole::cases(), fn ($role) => $role !== StaffRole::SuperAdmin))],
    'sans double authentification' => [fn () => User::factory()->staff(StaffRole::SuperAdmin)->create()],
    'désactivé' => [fn () => tap(confirmedAgent(StaffRole::SuperAdmin), fn (User $user) => $user->forceFill(['is_active' => false])->save())],
    'chargeur' => [fn () => User::factory()->inOrganization()->create()],
]);

test('un compte chargeur ne se gère pas ici', function () {
    $shipper = User::factory()->inOrganization()->unverified()->create();

    foreach (['updateStaff', 'deactivate', 'reactivate', 'sendActivationLink', 'sendPasswordReset'] as $ability) {
        expect(Gate::forUser($this->admin)->inspect($ability, $shipper)->message())->toBe(__('domain.staff_account_only'));
    }
});

test('les dossiers d’un agent désactivé lui restent, sont comptés, traités par un collègue et réattribués', function () {
    Storage::fake('private');
    $agent = confirmedAgent(StaffRole::BscOfficer);
    $colleague = confirmedAgent(StaffRole::BscOfficer);
    $organization = Organization::factory()->verified()->create();
    $inReview = bscAt(BscStatus::InReview, $organization, ['assigned_to' => $agent->id]);
    $incomplete = bscAt(BscStatus::Incomplete, $organization, ['assigned_to' => $agent->id]);
    bscAt(BscStatus::Validated, $organization, ['assigned_to' => $agent->id]);
    foreach ([FieldRequestStatus::Confirmed, FieldRequestStatus::Done] as $status) {
        FieldRequest::factory()->create()->forceFill(['status' => $status, 'assigned_to' => $agent->id])->save();
    }
    foreach ([TicketStatus::InProgress, TicketStatus::Received, TicketStatus::Closed] as $status) {
        Ticket::factory()->create()->forceFill(['status' => $status, 'assigned_to' => $agent->id])->save();
    }

    app(DeactivateStaffMember::class)->handle($agent, $this->admin, 'Départ');

    expect(AssignedFiles::count($agent))->toBe(['bsc' => 2, 'field' => 1, 'tickets' => 2])
        ->and($inReview->fresh()->assigned_to)->toBe($agent->id)->and($colleague->can('view', $inReview))->toBeTrue();

    app(AssignBscRequest::class)->handle($incomplete, $colleague, $colleague);
    app(ValidateBscRequest::class)->handle($inReview, $colleague, BscFeeDecision::Charged, 5000);
    expect(AssignedFiles::count($agent)['bsc'])->toBe(1)->and(AssignedFiles::count($colleague)['bsc'])->toBe(1);
});

test('les e-mails aux agents ne contiennent ni motif ni secret, et le journal aucune donnée personnelle', function (string $locale) {
    $agent = createStaff();
    app(UpdateStaffMember::class)->handle($agent, $this->admin, staffInput(['roles' => ['finance']]));
    app(DeactivateStaffMember::class)->handle($agent, $this->admin, 'Motif confidentiel');
    app()->setLocale($locale);

    $link = Notification::sent($agent, StaffActivationLink::class)->sole();
    $mails = [$link, Notification::sent($agent, StaffRolesChanged::class)->sole(), Notification::sent($agent, StaffDeactivated::class)->sole()];
    $html = array_map(fn ($notification) => (string) $notification->toMail($agent)->render(), $mails);

    expect($link)->toBeInstanceOf(ShouldBeEncrypted::class)
        ->and($link->toMail($agent)->actionUrl)->toContain('/reinitialiser-mot-de-passe/'.$link->token)
        ->and($html[1])->toContain(e(StaffRole::Finance->label()))
        ->and(ActivityLog::query()->get()->toJson())->not->toContain($link->token)->not->toContain('awa@example.com')->not->toContain('Awa Test');
    foreach ($html as $text) {
        expect($text)->not->toContain('notifications.')->not->toContain('confidentiel');
    }
})->with(['fr', 'en']);
