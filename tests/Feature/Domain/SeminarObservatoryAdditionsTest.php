<?php

use App\Actions\Observatory\DeletePublication;
use App\Actions\Observatory\RestorePublication;
use App\Actions\Seminar\DeleteSeminarSession;
use App\Enums\SeminarRegistrationStatus;
use App\Enums\StaffRole;
use App\Exceptions\ActionRefused;
use App\Models\ActivityLog;
use App\Models\ObservatoryPublication;
use App\Models\Organization;
use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

/** Compléments demandés par portail-admin : suppression d'une session créée par erreur, publication retirée rétablie. */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00:00');
    $this->trainer = User::factory()->staff(StaffRole::TrainingOfficer)->create();
    $this->editor = User::factory()->staff(StaffRole::Editor)->create();
    $this->code = function (Closure $run): string {
        try {
            $run();
        } catch (ActionRefused $e) {
            return $e->errorCode;
        }

        return 'aucune erreur';
    };
});

test('une session jamais publiée et sans inscription se supprime, avec le journal', function () {
    $draft = SeminarSession::factory()->create(['is_published' => false, 'starts_at' => '2027-03-01 08:00:00']);

    expect(fn () => app(DeleteSeminarSession::class)->handle($draft, $this->editor))->toThrow(AuthorizationException::class);

    app(DeleteSeminarSession::class)->handle($draft, $this->trainer);

    expect(SeminarSession::query()->find($draft->id))->toBeNull()
        ->and(SeminarSession::withTrashed()->find($draft->id)->deleted_at)->not->toBeNull()
        ->and(ActivityLog::query()->where('action', 'seminar_session.deleted')->sole()->user_id)->toBe($this->trainer->id);
});

test('session publiée, annulée ou avec une inscription (même annulée) : suppression refusée', function () {
    $published = SeminarSession::factory()->create(['starts_at' => '2027-03-01 08:00:00']);
    $cancelled = SeminarSession::factory()->create(['is_published' => false, 'starts_at' => '2027-03-01 08:00:00', 'cancelled_at' => now(), 'cancellation_reason' => 'Report']);
    $withRegistration = SeminarSession::factory()->create(['is_published' => false, 'starts_at' => '2027-03-01 08:00:00']);
    SeminarRegistration::factory()->for($withRegistration, 'session')->for(Organization::factory()->verified())
        ->create(['status' => SeminarRegistrationStatus::Cancelled]);

    expect(($this->code)(fn () => app(DeleteSeminarSession::class)->handle($published, $this->trainer)))->toBe('seminar.session_published')
        ->and(($this->code)(fn () => app(DeleteSeminarSession::class)->handle($cancelled, $this->trainer)))->toBe('seminar.session_cancelled')
        ->and(($this->code)(fn () => app(DeleteSeminarSession::class)->handle($withRegistration, $this->trainer)))->toBe('seminar.session_has_registrations')
        ->and(SeminarSession::query()->count())->toBe(3);
});

test('une publication retirée se liste et se rétablit non publiée, avec le journal', function () {
    $publication = ObservatoryPublication::factory()->create(['is_published' => true, 'published_at' => '2027-01-01']);
    app(DeletePublication::class)->handle($publication, $this->editor);

    expect(ObservatoryPublication::onlyTrashed()->pluck('id')->all())->toBe([$publication->id])
        ->and(fn () => app(RestorePublication::class)->handle($publication, $this->trainer))->toThrow(AuthorizationException::class);

    expect(app(RestorePublication::class)->handle($publication, $this->editor))->toBeTrue();

    expect($publication->fresh())->deleted_at->toBeNull()->is_published->toBeFalse()
        ->and(ObservatoryPublication::onlyTrashed()->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'observatory_publication.restored')->sole()->changes)->toBe(['was_published' => true])
        ->and(app(RestorePublication::class)->handle($publication->fresh(), $this->editor))->toBeFalse();
});
