<?php

use App\Actions\Bsc\CreateBscDraft;
use App\Actions\Organization\LeaveOrganization;
use App\Actions\Organization\RemoveMember;
use App\Actions\Organization\SwitchOrganization;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Exceptions\ActionRefused;
use App\Models\ActivityLog;
use App\Models\BscRequest;
use App\Models\Organization;
use App\Models\User;
use App\Support\Organization\ActiveOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    $this->first = Organization::factory()->verified()->create(['legal_name' => 'Première SA']);
    $this->second = Organization::factory()->verified()->create(['legal_name' => 'Seconde SA']);
    $this->user = User::factory()->inOrganization($this->first)->inOrganization($this->second, OrganizationRole::Agent)->create();
    $this->switch = fn (Organization $organization, ?User $user = null) => app(SwitchOrganization::class)->handle($user ?? $this->user, $organization);
});

test('sans choix, la première structure rejointe est active ; le choix est gardé et journalisé une fois', function () {
    expect($this->user->currentOrganization()->is($this->first))->toBeTrue();

    ($this->switch)($this->second);
    ($this->switch)($this->second);

    expect($this->user->fresh())->currentOrganization()->is($this->second)->toBeTrue()->organizationRole()->toBe(OrganizationRole::Agent)
        ->and(ActivityLog::query()->where('action', 'account.organization_switched')->sole())->user_id->toBe($this->user->id)->changes->toBe(['organization' => $this->second->uuid]);
});

test('lire la structure active et le rôle ne coûte qu’une requête', function () {
    ($this->switch)($this->second);
    $user = $this->user->fresh();
    DB::enableQueryLog();

    $user->currentOrganization();
    $user->organizationRole();
    $user->currentOrganization();

    expect(DB::getQueryLog())->toHaveCount(1);
});

test('une structure en attente, refusée ou suspendue peut être choisie', function (VerificationStatus $status) {
    $this->second->forceFill(['verification_status' => $status])->save();

    expect(($this->switch)($this->second)->currentOrganization()->is($this->second))->toBeTrue();
})->with([VerificationStatus::Pending, VerificationStatus::Rejected, VerificationStatus::Suspended]);

test('on ne choisit qu’une structure dont on est membre accepté', function (Closure $prepare) {
    $target = Organization::factory()->verified()->create();
    $user = $prepare($this->user, $target);

    expect(fn () => ($this->switch)($target, $user))->toThrow(fn (AuthorizationException $e) => expect($e->status())->toBe(404))
        ->and($user->fresh()->current_organization_id)->toBeNull();
})->with([
    'étranger' => [fn (User $user) => $user],
    'invitation pas encore acceptée' => [function (User $user, Organization $target) {
        $user->organizations()->attach($target, ['role' => OrganizationRole::Agent, 'invited_at' => now()]);

        return $user;
    }],
    'retiré entre-temps, page déjà ouverte' => [function (User $user, Organization $target) {
        $user->organizations()->attach($target, ['role' => OrganizationRole::Agent, 'accepted_at' => now()]);
        $user->load('organizations');
        DB::table('organization_user')->where('organization_id', $target->id)->delete();

        return $user;
    }],
    'agent OIC' => [fn () => User::factory()->staff(StaffRole::AccountOfficer)->create()],
]);

test('un membre retiré de la structure active perd l’accès aussitôt et bascule sur une autre', function () {
    $bsc = BscRequest::factory()->for($this->second)->create();
    $owner = User::factory()->inOrganization($this->second)->create();
    ($this->switch)($this->second);
    expect($this->user->can('view', $bsc))->toBeTrue();

    app(RemoveMember::class)->handle($this->second, $owner, User::query()->find($this->user->id));

    $user = $this->user->fresh();
    expect($user->currentOrganization()->is($this->first))->toBeTrue()->and($user->can('view', $bsc))->toBeFalse()
        ->and($user->can('view', $this->second))->toBeFalse();
});

test('quitter la structure active ramène à une autre, sans fermer les connexions', function () {
    ($this->switch)($this->second);

    expect(app(LeaveOrganization::class)->handle($this->second, $this->user))->toBeFalse()
        ->and($this->user->fresh()->currentOrganization()->is($this->first))->toBeTrue();
});

test('la structure affichée est comparée à la structure active', function () {
    expect(ActiveOrganization::expect($this->user, null)->is($this->first))->toBeTrue()
        ->and(ActiveOrganization::expect($this->user, strtoupper($this->first->uuid))->is($this->first))->toBeTrue();

    ($this->switch)($this->second);

    foreach ([$this->first->uuid, Organization::factory()->create()->uuid, 'x', ''] as $shown) {
        expect(fn () => ActiveOrganization::expect($this->user, $shown))->toThrow(fn (ActionRefused $e) => expect($e)
            ->getStatusCode()->toBe(409)->errorCode->toBe('organization.not_active')->extra->toBe(['active_organization' => ['uuid' => $this->second->uuid, 'legal_name' => 'Seconde SA']]));
    }
});

test('deux onglets : le refus garde la saisie, sans la structure affichée ni mot de passe', function () {
    Route::middleware('web')->post('/_test/onglet', fn () => ActiveOrganization::expect(request()->user(), request('organization')));
    $shown = $this->first->uuid;
    ($this->switch)($this->second);

    $this->actingAs($this->user)->from('/formulaire')->post('/_test/onglet', ['organization' => $shown, 'vessel_name' => 'Navire', 'password' => 'secret'])
        ->assertRedirect('/formulaire')->assertSessionHas('error', __('domain.organization_not_active', ['organization' => 'Seconde SA']));
    expect(session()->getOldInput())->toBe(['vessel_name' => 'Navire']);
});

test('une création rejouée après un changement de structure rend le premier dossier', function () {
    $key = (string) Str::uuid();
    $create = fn (User $user) => app(CreateBscDraft::class)->handle($user->currentOrganization(), $user, ['client_uuid' => $key]);
    $bsc = $create($this->user);
    ($this->switch)($this->second);

    $replayed = $create($this->user);
    expect($replayed->is($bsc))->toBeTrue()->and($replayed->wasRecentlyCreated)->toBeFalse()->and(BscRequest::query()->count())->toBe(1);

    // Un collègue qui n'est pas membre de la première structure ne reçoit jamais ce dossier.
    $colleague = User::factory()->inOrganization($this->second)->create();
    expect($create($colleague))->wasRecentlyCreated->toBeTrue()->organization_id->toBe($this->second->id);
});
