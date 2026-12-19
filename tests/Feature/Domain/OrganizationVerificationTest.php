<?php

use App\Actions\Organization\ReactivateOrganization;
use App\Actions\Organization\RejectOrganization;
use App\Actions\Organization\ResubmitOrganization;
use App\Actions\Organization\SuspendOrganization;
use App\Actions\Organization\VerifyOrganization;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Exceptions\InvalidTransition;
use App\Models\ActivityLog;
use App\Models\BscRequest;
use App\Models\Device;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Organization\OrganizationStatusUpdated;
use App\Notifications\Organization\OrganizationToReview;
use App\Services\Push\PushSender;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->agent = User::factory()->staff(StaffRole::AccountOfficer)->create();
    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
});

test('le cycle de vérification écrit l’historique, le journal et prévient les bons destinataires', function () {
    Notification::fake();
    $data = ['legal_name' => 'Corrigée', 'profile' => 'exporter', 'ncc' => 'NCC2', 'rccm' => 'R2'];

    app(RejectOrganization::class)->handle($this->organization, $this->agent, 'RCCM illisible');
    expect($this->organization->fresh())->verification_status->toBe(VerificationStatus::Rejected)->rejection_reason->toBe('RCCM illisible');

    app(ResubmitOrganization::class)->handle($this->organization, $this->owner, $data);
    expect($this->organization->fresh())->legal_name->toBe('Corrigée')->rejection_reason->toBeNull();
    Notification::assertSentTo($this->agent, OrganizationToReview::class);

    app(VerifyOrganization::class)->handle($this->organization, $this->agent);
    expect($this->organization->fresh())->verified_by->toBe($this->agent->id)->verified_at->not->toBeNull();

    app(SuspendOrganization::class)->handle($this->organization, $this->agent, 'Contrôle');
    app(ReactivateOrganization::class)->handle($this->organization, $this->agent);

    expect($this->organization->statusHistories()->pluck('to')->reverse()->values()->all())->toBe(['rejected', 'pending', 'verified', 'suspended', 'verified'])
        ->and($this->organization->statusHistories()->pluck('comment')->filter()->sort()->values()->all())->toBe(['Contrôle', 'RCCM illisible'])
        ->and(ActivityLog::query()->where('subject_type', 'organization')->count())->toBe(5);
    Notification::assertSentToTimes($this->owner, OrganizationStatusUpdated::class, 4);
});

test('une transition interdite est refusée sans rien écrire', function () {
    expect(fn () => app(ReactivateOrganization::class)->handle($this->organization, $this->agent))->toThrow(InvalidTransition::class)
        ->and(fn () => app(SuspendOrganization::class)->handle($this->organization, $this->agent, 'x'))->toThrow(InvalidTransition::class)
        ->and($this->organization->statusHistories()->count())->toBe(0);

    $this->organization->forceFill(['verification_status' => VerificationStatus::Suspended])->save();
    expect(fn () => app(VerifyOrganization::class)->handle($this->organization, $this->agent))->toThrow(InvalidTransition::class);
});

test('le statut vérifié est celui de la base, pas celui d’une instance en retard', function () {
    $stale = Organization::query()->find($this->organization->id);
    app(VerifyOrganization::class)->handle($this->organization, $this->agent);

    expect(fn () => app(RejectOrganization::class)->handle($stale, $this->agent, 'x'))->toThrow(InvalidTransition::class);
});

test('seul un gestionnaire des comptes instruit une structure', function () {
    foreach ([$this->owner, User::factory()->staff(StaffRole::BscOfficer)->create(), User::factory()->staff(StaffRole::AccountOfficer)->create(['is_active' => false])] as $user) {
        expect(fn () => app(VerifyOrganization::class)->handle($this->organization, $user))->toThrow(AuthorizationException::class);
    }

    app(VerifyOrganization::class)->handle($this->organization, User::factory()->staff(StaffRole::SuperAdmin)->create());
    expect($this->organization->fresh()->isVerified())->toBeTrue();
});

test('un simple agent de la structure, ou un étranger, ne la renvoie pas', function () {
    app(RejectOrganization::class)->handle($this->organization, $this->agent, 'x');

    $member = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    $stranger = User::factory()->inOrganization()->create();

    expect($member->can('resubmit', $this->organization))->toBeFalse()->and($stranger->can('resubmit', $this->organization))->toBeFalse();
});

test('409 dans l’API, message flash sur le web', function () {
    $run = fn () => app(ReactivateOrganization::class)->handle($this->organization, $this->agent);
    Route::post('/api/v1/_transition', $run);
    Route::post('/_transition', $run)->middleware('web');

    $this->postJson('/api/v1/_transition')->assertConflict()->assertJsonPath('code', 'organization.invalid_transition');
    $this->from('/aide')->post('/_transition')->assertRedirect('/aide')->assertSessionHas('error');
});

test('un dossier d’une autre structure est introuvable', function () {
    Route::get('/api/v1/_bsc/{bsc}', fn (BscRequest $bsc) => ['ok' => Gate::authorize('view', $bsc)->allowed()])->middleware(['api', 'auth:sanctum']);
    $bsc = BscRequest::factory()->for($this->organization)->create();
    $as = function (User $user) use ($bsc) {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t', ['shipper'])->plainTextToken)->getJson("/api/v1/_bsc/{$bsc->uuid}");
    };

    $as($this->owner)->assertOk();
    $as(User::factory()->inOrganization()->create())->assertNotFound()->assertJsonPath('code', 'not_found');

    expect(User::factory()->staff(StaffRole::BscOfficer)->create()->can('view', $bsc))->toBeTrue()
        ->and(User::factory()->staff(StaffRole::FieldOfficer)->create()->can('view', $bsc))->toBeFalse();
});

test('la notification part en base et en push, et un jeton refusé est supprimé', function () {
    Device::factory()->for($this->owner)->create(['push_token' => 'bon']);
    Device::factory()->for($this->owner)->create(['push_token' => 'mort']);
    $sender = app(PushSender::class);
    $sender->rejected = ['mort'];

    app(VerifyOrganization::class)->handle($this->organization, $this->agent);

    expect($sender->sent)->toHaveCount(1)
        ->and($sender->sent[0]['message']->data)->toBe(['type' => 'organization', 'uuid' => $this->organization->uuid])
        ->and($this->owner->devices()->pluck('push_token')->all())->toBe(['bon'])
        ->and($this->owner->notifications()->sole()->data)->toMatchArray(['type' => 'organization', 'status' => 'verified', 'title' => 'Votre structure est vérifiée']);
});
