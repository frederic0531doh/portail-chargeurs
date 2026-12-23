<?php

use App\Enums\StaffRole;
use App\Models\ActivityLog;
use App\Models\ObservatoryPublication;
use App\Models\Organization;
use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/** Compléments de l'administration : brouillon de séminaire supprimé, publication de l'Observatoire rétablie. */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    Notification::fake();
});

test('supprimer un brouillon de session : bouton présent, session retirée et journalisée', function () {
    $officer = confirmedAgent(StaffRole::TrainingOfficer);
    $draft = SeminarSession::factory()->create(['is_published' => false, 'title_fr' => 'Session créée par erreur']);
    $this->actingAs($officer);

    $this->get(route('admin.seminars.show', $draft))->assertSee('Supprimer le brouillon');
    $this->delete(route('admin.seminars.destroy', $draft))->assertRedirect(route('admin.seminars.index'))->assertSessionHas('success');

    expect($draft->fresh()->trashed())->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'seminar_session.deleted')->where('user_id', $officer->id)->exists())->toBeTrue();
});

test('supprimer une session publiée ou avec inscription : bouton absent, refus en flash', function () {
    $this->actingAs(confirmedAgent(StaffRole::TrainingOfficer));
    $published = SeminarSession::factory()->create();
    $withRegistration = SeminarSession::factory()->create(['is_published' => false]);
    SeminarRegistration::factory()->for($withRegistration, 'session')->for(Organization::factory()->verified())->create();

    $this->get(route('admin.seminars.show', $published))->assertDontSee('Supprimer le brouillon');
    $this->get(route('admin.seminars.show', $withRegistration))->assertDontSee('Supprimer le brouillon');

    $this->delete(route('admin.seminars.destroy', $published))->assertRedirect(route('admin.seminars.show', $published))
        ->assertSessionHas('error', __('domain.seminar_session_published'));
    $this->delete(route('admin.seminars.destroy', $withRegistration))->assertSessionHas('error', __('domain.seminar_session_has_registrations'));
    expect($published->fresh()->trashed())->toBeFalse()->and($withRegistration->fresh()->trashed())->toBeFalse();

    $this->actingAs(confirmedAgent(StaffRole::Editor))->delete(route('admin.seminars.destroy', $published))->assertForbidden();
});

test('publications retirées : onglet « Retirées », rétablissement non publié et journalisé', function () {
    $editor = confirmedAgent(StaffRole::Editor);
    $live = ObservatoryPublication::factory()->create(['title_fr' => 'Bulletin en ligne']);
    $withdrawn = ObservatoryPublication::factory()->create(['title_fr' => 'Bulletin retiré']);
    $withdrawn->delete();
    $this->actingAs($editor);

    $this->get(route('admin.observatory.index'))->assertSee('Bulletin en ligne')->assertDontSee('Bulletin retiré')
        ->assertSeeHtml('Tous <span class="badge badge-sm tabular-nums">1</span>')->assertSeeHtml('Retirées <span class="badge badge-sm tabular-nums">1</span>');
    $this->get(route('admin.observatory.index', ['statut' => 'retirees']))->assertSee('Bulletin retiré')->assertDontSee('Bulletin en ligne')->assertSee('Rétablir');

    $this->post(route('admin.observatory.publications.restore', $withdrawn))
        ->assertRedirect(route('admin.observatory.publications.show', $withdrawn))
        ->assertSessionHas('success', fn (string $message) => str_contains($message, 'non publiée'));

    expect($withdrawn->fresh())->trashed()->toBeFalse()->is_published->toBeFalse()
        ->and(ActivityLog::query()->where('action', 'observatory_publication.restored')->where('user_id', $editor->id)->exists())->toBeTrue();
    $this->get(route('admin.observatory.publications.show', $withdrawn))->assertSee('Publication rétablie, non publiée');

    $this->post(route('admin.observatory.publications.restore', $live))->assertSessionHas('info');
    $this->actingAs(confirmedAgent(StaffRole::TrainingOfficer))->post(route('admin.observatory.publications.restore', $withdrawn))->assertForbidden();
});
