<?php

use App\Actions\Organization\AcceptInvitation;
use App\Actions\Organization\CancelInvitation;
use App\Actions\Organization\ChangeMemberRole;
use App\Actions\Organization\InviteMember;
use App\Actions\Organization\LeaveOrganization;
use App\Actions\Organization\RegisterInvitedMember;
use App\Actions\Organization\RemoveMember;
use App\Actions\Organization\ResendInvitation;
use App\Enums\OrganizationInvitationStatus;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Exceptions\ActionRefused;
use App\Exceptions\RegistrationClosed;
use App\Models\ActivityLog;
use App\Models\BscRequest;
use App\Models\Device;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\Organization\MemberInvited;
use App\Notifications\Organization\MemberRemoved;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
});

function invite(string $email = 'invite@example.com', OrganizationRole $role = OrganizationRole::Manager): OrganizationInvitation
{
    return app(InviteMember::class)->handle(test()->organization, test()->owner, $email, $role);
}

/** Jeton du dernier e-mail d'invitation : il n'existe nulle part ailleurs. */
function sentToken(): string
{
    return Notification::sent(new AnonymousNotifiable, MemberInvited::class)->last()->token;
}

/** Code de l'erreur métier levée, ou null. */
function refusal(Closure $run): ?string
{
    try {
        $run();
    } catch (ActionRefused $e) {
        return $e->errorCode;
    }

    return null;
}

function newMember(array $data = []): array
{
    return ['name' => 'Awa Test', 'phone' => '+225 01 02 03 04 05', 'password' => 'motdepasse2026', 'terms_accepted' => true, ...$data];
}

test('une personne nouvelle crée son compte depuis l’invitation et rejoint la structure', function () {
    Setting::put('terms_version', 'v-test');
    $invitation = invite('Nouvelle@Example.com');
    $token = sentToken();

    expect($invitation->email)->toBe('nouvelle@example.com')->and($invitation->fresh()->token_hash)->toBe(hash('sha256', $token));

    $user = app(RegisterInvitedMember::class)->handle($token, newMember(['email' => 'pirate@example.com']), 'en');

    expect($user->fresh())->email->toBe('nouvelle@example.com')->email_verified_at->not->toBeNull()->locale->toBe('en')
        ->terms_accepted_at->not->toBeNull()->terms_version->toBe('v-test')->isShipper()->toBeTrue()
        ->and($user->organizationRole($this->organization))->toBe(OrganizationRole::Manager)
        ->and($user->currentOrganization()->membership->invited_at)->not->toBeNull()
        ->and($invitation->fresh())->status()->toBe(OrganizationInvitationStatus::Accepted)->token_hash->toBeNull()
        ->and(refusal(fn () => app(RegisterInvitedMember::class)->handle($token, newMember(), 'fr')))->toBe('invitation.invalid');
});

test('le nouveau compte suit les règles du mot de passe et des conditions d’utilisation', function () {
    invite();

    expect(fn () => app(RegisterInvitedMember::class)->handle(sentToken(), newMember(['password' => 'court1', 'terms_accepted' => false]), 'fr'))
        ->toThrow(fn (ValidationException $e) => expect(array_keys($e->errors()))->toEqualCanonicalizing(['password', 'terms_accepted']))
        ->and(User::query()->where('email', 'invite@example.com')->exists())->toBeFalse();
});

test('en production, l’invitation ne contourne pas la fermeture des inscriptions', function () {
    invite();
    $token = sentToken();
    $this->app->detectEnvironment(fn () => 'production');

    expect(fn () => app(RegisterInvitedMember::class)->handle($token, newMember(), 'fr'))->toThrow(RegistrationClosed::class);
});

test('une personne déjà inscrite accepte avec son compte, et garde son autre structure', function () {
    $other = Organization::factory()->verified()->create();
    $user = User::factory()->inOrganization($other)->create(['email' => 'invite@example.com']);
    invite();
    $token = sentToken();

    expect(refusal(fn () => app(RegisterInvitedMember::class)->handle($token, newMember(), 'fr')))->toBe('invitation.account_exists');
    app(AcceptInvitation::class)->handle($token, $user);

    expect($user->organizations()->pluck('organizations.id')->all())->toBe([$other->id, $this->organization->id])
        ->and($user->organizationRole($this->organization))->toBe(OrganizationRole::Manager)
        ->and(refusal(fn () => app(AcceptInvitation::class)->handle($token, $user)))->toBe('invitation.invalid');
});

test('l’invitation n’est acceptée que par un compte chargeur vérifié à l’adresse invitée', function (Closure $user, string $code) {
    invite();
    $account = $user();

    expect(refusal(fn () => app(AcceptInvitation::class)->handle(sentToken(), $account)))->toBe($code)
        ->and($this->organization->members()->count())->toBe(1)
        ->and($this->organization->invitations()->sole()->status())->toBe(OrganizationInvitationStatus::Pending);
})->with([
    'autre adresse' => [fn () => User::factory()->inOrganization()->create(), 'invitation.wrong_account'],
    'agent OIC' => [fn () => User::factory()->staff(StaffRole::Support)->create(['email' => 'invite@example.com']), 'auth.shipper_only'],
    'compte désactivé' => [fn () => User::factory()->create(['email' => 'invite@example.com', 'is_active' => false]), 'auth.account_disabled'],
    'e-mail non vérifié' => [fn () => User::factory()->unverified()->create(['email' => 'invite@example.com']), 'auth.unverified'],
]);

test('un lien expiré, annulé ou remplacé ne fonctionne plus', function () {
    $invitation = invite();
    $first = sentToken();
    $accept = fn (string $token) => refusal(fn () => app(RegisterInvitedMember::class)->handle($token, newMember(), 'fr'));

    $this->travel(7)->days();
    $this->travel(1)->minutes();
    expect($accept($first))->toBe('invitation.invalid')->and($invitation->fresh()->status())->toBe(OrganizationInvitationStatus::Expired);

    app(ResendInvitation::class)->handle($invitation, $this->owner);
    $second = sentToken();
    expect($second)->not->toBe($first)->and($accept($first))->toBe('invitation.invalid')
        ->and($invitation->fresh()->status())->toBe(OrganizationInvitationStatus::Pending);

    app(CancelInvitation::class)->handle($invitation, $this->owner);
    expect($accept($second))->toBe('invitation.invalid')
        ->and(refusal(fn () => app(ResendInvitation::class)->handle($invitation, $this->owner)))->toBe('organization.invitation_closed')
        ->and(refusal(fn () => app(CancelInvitation::class)->handle($invitation, $this->owner)))->toBe('organization.invitation_closed');
});

test('une adresse n’a qu’une invitation en cours ; un membre n’est pas réinvité', function () {
    $invitation = invite();
    expect(refusal(fn () => invite('INVITE@example.com')))->toBe('organization.invitation_exists')
        ->and(refusal(fn () => invite($this->owner->email)))->toBe('organization.already_member');

    $this->travel(8)->days();
    invite();
    expect($invitation->fresh()->status())->toBe(OrganizationInvitationStatus::Cancelled)
        ->and($this->organization->invitations()->unanswered()->count())->toBe(1);
});

test('les envois sont limités par adresse et par structure', function () {
    config(['portail.organization.invitations_per_address_per_day' => 2, 'portail.organization.invitations_per_hour' => 3]);
    $invitation = invite();
    app(ResendInvitation::class)->handle($invitation, $this->owner);
    $hash = $invitation->fresh()->token_hash;

    expect(refusal(fn () => app(ResendInvitation::class)->handle($invitation, $this->owner)))->toBe('organization.too_many_invitations')
        ->and($invitation->fresh()->token_hash)->toBe($hash); // le dernier lien envoyé reste valable

    invite('deux@example.com');
    expect(refusal(fn () => invite('trois@example.com')))->toBe('organization.too_many_invitations')
        ->and($this->organization->invitations()->count())->toBe(2);
});

test('l’e-mail d’invitation est chiffré en file et ne laisse passer ni lien ni HTML du nom de la structure', function () {
    $this->organization->update(['legal_name' => 'Piège [cliquez](https://pirate.example) <b>SA</b>']);
    $invitation = invite();
    $notification = new MemberInvited($invitation, 'jeton-de-test');
    $html = (string) $notification->toMail(new AnonymousNotifiable)->render();

    expect($notification)->toBeInstanceOf(ShouldBeEncrypted::class)
        ->and($html)->toContain('/invitation/jeton-de-test')->toContain('Piège')->not->toContain('href="https://pirate.example')->not->toContain('<b>SA</b>');
});

test('un membre retiré perd l’accès et ses connexions ; ses dossiers restent', function () {
    config(['session.driver' => 'database']);
    $member = User::factory()->inOrganization($this->organization, OrganizationRole::Manager)->create();
    $bsc = BscRequest::factory()->for($this->organization)->create(['created_by' => $member->id]);
    $member->createToken('Mobile', ['shipper']);
    Device::factory()->for($member)->create();
    DB::table('sessions')->insert(['id' => 's1', 'user_id' => $member->id, 'payload' => '', 'last_activity' => 1]);

    app(RemoveMember::class)->handle($this->organization, $this->owner, $member);

    expect($member->can('view', $bsc))->toBeFalse()->and($member->currentOrganization())->toBeNull()
        ->and($member->tokens()->count() + $member->devices()->count() + DB::table('sessions')->count())->toBe(0)
        ->and($bsc->fresh()->created_by)->toBe($member->id)->and($this->owner->can('view', $bsc))->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'organization.member_removed')->sole())->user_id->toBe($this->owner->id)->changes->toBe(['member' => $member->uuid, 'role' => 'manager']);
    Notification::assertSentTo($member, MemberRemoved::class);
});

test('le retrait ne touche pas les autres structures du membre', function () {
    $other = Organization::factory()->verified()->create();
    $member = User::factory()->inOrganization($this->organization)->inOrganization($other)->create();
    $member->createToken('Mobile', ['shipper']);

    app(RemoveMember::class)->handle($this->organization, $this->owner, $member);

    expect($member->currentOrganization()->id)->toBe($other->id)->and($member->tokens()->count())->toBe(1)
        ->and($member->can('view', $this->organization))->toBeFalse();
});

test('la structure garde toujours un titulaire actif', function (Closure $secondOwner) {
    $secondOwner($this->organization);

    expect(refusal(fn () => app(LeaveOrganization::class)->handle($this->organization, $this->owner)))->toBe('organization.last_owner')
        ->and(refusal(fn () => app(ChangeMemberRole::class)->handle($this->organization, $this->owner, $this->owner, OrganizationRole::Agent)))->toBe('organization.last_owner')
        ->and(refusal(fn () => app(RemoveMember::class)->handle($this->organization, $this->owner, $this->owner)))->toBe('organization.own_membership')
        ->and($this->owner->fresh()->organizationRole($this->organization))->toBe(OrganizationRole::Owner);
})->with([
    'seul titulaire' => [fn () => null],
    'autre membre non titulaire' => [fn (Organization $organization) => User::factory()->inOrganization($organization, OrganizationRole::Manager)->create()],
    'autre titulaire désactivé' => [fn (Organization $organization) => User::factory()->inOrganization($organization)->create(['is_active' => false])],
    'autre titulaire non vérifié' => [fn (Organization $organization) => User::factory()->unverified()->inOrganization($organization)->create()],
]);

test('un titulaire part quand un autre reste ; ses invitations en cours sont annulées', function () {
    $second = User::factory()->inOrganization($this->organization)->create();
    $invitation = invite();

    expect(app(LeaveOrganization::class)->handle($this->organization, $this->owner))->toBeTrue()
        ->and($invitation->fresh()->status())->toBe(OrganizationInvitationStatus::Cancelled)
        ->and($this->organization->members()->pluck('users.id')->all())->toBe([$second->id]);
});

test('un changement de rôle s’applique aussitôt et est journalisé', function () {
    $member = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    expect($member->can('submit', $this->organization))->toBeFalse();

    app(ChangeMemberRole::class)->handle($this->organization, $this->owner, $member, OrganizationRole::Manager);

    expect($member->can('submit', $this->organization))->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'organization.member_role_changed')->sole()->changes)->toBe(['member' => $member->uuid, 'from' => 'agent', 'to' => 'manager']);
});

test('un titulaire retiré entre-temps n’agit plus, même avec une page déjà ouverte', function () {
    $second = User::factory()->inOrganization($this->organization)->create();
    expect($second->can('manageMembers', $this->organization))->toBeTrue(); // rôle gardé en mémoire
    app(RemoveMember::class)->handle($this->organization, $this->owner, User::query()->find($second->id));

    expect(fn () => app(RemoveMember::class)->handle($this->organization, $second, $this->owner))->toThrow(AuthorizationException::class)
        ->and($this->owner->fresh()->organizationRole($this->organization))->toBe(OrganizationRole::Owner);
});

test('seul un titulaire gère les membres', function () {
    $invitation = invite();
    $target = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();

    foreach ([OrganizationRole::Manager, OrganizationRole::Agent, null] as $role) {
        $user = $role ? User::factory()->inOrganization($this->organization, $role)->create() : User::factory()->inOrganization()->create();

        foreach ([
            fn () => app(InviteMember::class)->handle($this->organization, $user, 'x@example.com', OrganizationRole::Owner),
            fn () => app(ResendInvitation::class)->handle($invitation, $user),
            fn () => app(CancelInvitation::class)->handle($invitation, $user),
            fn () => app(ChangeMemberRole::class)->handle($this->organization, $user, $user, OrganizationRole::Owner),
            fn () => app(RemoveMember::class)->handle($this->organization, $user, $target),
        ] as $run) {
            expect($run)->toThrow(AuthorizationException::class);
        }
    }
});

test('le journal ne contient ni nom, ni adresse, ni jeton', function () {
    invite('secret@example.com');
    $token = sentToken();
    app(RegisterInvitedMember::class)->handle($token, newMember(['name' => 'Nom Secret']), 'fr');
    $log = ActivityLog::query()->get()->toJson();

    expect($log)->toContain('organization.member_joined')->not->toContain('secret@example.com')->not->toContain('Nom Secret')->not->toContain($token);
});

test('une invitation close est effacée après le délai de conservation', function () {
    $old = OrganizationInvitation::factory()->create(['cancelled_at' => now()->subDays(31)]);
    $recent = OrganizationInvitation::factory()->create(['cancelled_at' => now()->subDays(29)]);
    $open = OrganizationInvitation::factory()->create();

    $this->artisan('model:prune', ['--model' => [OrganizationInvitation::class]])->assertSuccessful();

    expect($old->fresh())->toBeNull()->and($recent->fresh())->not->toBeNull()->and($open->fresh())->not->toBeNull();
});
