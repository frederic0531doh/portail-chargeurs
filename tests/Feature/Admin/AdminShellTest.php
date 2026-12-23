<?php

use App\Enums\BscStatus;
use App\Enums\ConvoyEventType;
use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Enums\StaffRole;
use App\Enums\TicketStatus;
use App\Enums\VerificationStatus;
use App\Models\BscDocument;
use App\Models\BscRequest;
use App\Models\Convoy;
use App\Models\ConvoyEvent;
use App\Models\DutDocument;
use App\Models\FieldRequest;
use App\Models\Organization;
use App\Models\OrganizationDocument;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Organization\OrganizationToReview;
use App\Support\Admin\AdminModule;
use App\Support\Admin\Attachment;
use App\Support\Admin\DashboardData;
use App\Support\Admin\RecordAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

test('chaque rôle ne voit que ses modules', function (StaffRole $role, array $modules) {
    $response = $this->actingAs(confirmedAgent($role))->get('/admin')->assertOk();

    foreach (AdminModule::cases() as $module) {
        in_array($module, $modules, true)
            ? $response->assertSeeHtml('<span class="min-w-0 flex-1">'.e($module->label()))
            : $response->assertDontSeeHtml('<span class="min-w-0 flex-1">'.e($module->label()));
    }
})->with([
    'super_admin' => [StaffRole::SuperAdmin, AdminModule::cases()],
    'account_officer' => [StaffRole::AccountOfficer, [AdminModule::Organizations, AdminModule::Cards]],
    'bsc_officer' => [StaffRole::BscOfficer, [AdminModule::Bsc]],
    'dut_officer' => [StaffRole::DutOfficer, [AdminModule::Dut]],
    'freight_manager' => [StaffRole::FreightManager, [AdminModule::Freight]],
    'fleet_supervisor' => [StaffRole::FleetSupervisor, [AdminModule::Convoys]],
    'field_officer' => [StaffRole::FieldOfficer, [AdminModule::Parking, AdminModule::Warehouse, AdminModule::Transit, AdminModule::Escort]],
    'training_officer' => [StaffRole::TrainingOfficer, [AdminModule::Seminars]],
    'editor' => [StaffRole::Editor, [AdminModule::Observatory, AdminModule::Services, AdminModule::Notices, AdminModule::Documents, AdminModule::Notifications]],
    'support' => [StaffRole::Support, [AdminModule::Tickets]],
    'finance' => [StaffRole::Finance, [AdminModule::Payments]],
]);

test('les rôles se cumulent', function () {
    $agent = confirmedAgent(StaffRole::BscOfficer, StaffRole::Finance);

    expect(collect(AdminModule::menuFor($agent))->flatten()->all())->toBe([AdminModule::Bsc, AdminModule::Payments])
        ->and($agent->can('admin.bsc'))->toBeTrue()->and($agent->can('admin.tickets'))->toBeFalse()
        ->and(User::factory()->inOrganization()->create()->can('admin.bsc'))->toBeFalse();
});

test('les badges comptent les dossiers à traiter, selon le rôle', function () {
    BscRequest::factory()->count(2)->create(['status' => BscStatus::Submitted]);
    BscRequest::factory()->create(['status' => BscStatus::InReview]);
    BscRequest::factory()->create(['status' => BscStatus::Draft]);
    BscRequest::factory()->create(['status' => BscStatus::Validated]);
    Ticket::factory()->create(['status' => TicketStatus::Received]);
    Organization::query()->update(['verification_status' => VerificationStatus::Verified]);

    $badge = fn (string $module, int $count) => 'data-queue="'.$module.'">'.$count.'<';

    $this->actingAs(confirmedAgent(StaffRole::BscOfficer))->get('/admin')
        ->assertSeeHtml($badge('bsc', 3))->assertDontSeeHtml('data-queue="tickets"')->assertDontSee('Tickets ouverts');
    $this->actingAs(confirmedAgent(StaffRole::Support))->get('/admin')
        ->assertSeeHtml($badge('tickets', 1))->assertDontSeeHtml('data-queue="bsc"')->assertDontSee('BSC à instruire');
    $this->actingAs(confirmedAgent(StaffRole::SuperAdmin))->get('/admin')
        ->assertSeeHtml($badge('bsc', 3))->assertSeeHtml($badge('tickets', 1))->assertDontSeeHtml('data-queue="organizations"');
});

test('un module non livré est « à venir » et sans lien', function () {
    expect(AdminModule::Settings->url())->toBeNull();
    $html = $this->actingAs(confirmedAgent(StaffRole::SuperAdmin))->get('/admin')->assertSee('à venir')->getContent();
    expect($html)->not->toContain('href="'.url('/admin/parametres'));
});

test('le tableau de bord ne donne que les chiffres du rôle', function () {
    $this->travelTo('2026-12-19 12:00:00');
    $field = confirmedAgent(StaffRole::FieldOfficer);
    $convoy = Convoy::factory()->create();

    FieldRequest::factory()->create(['type' => FieldRequestType::Escort, 'status' => FieldRequestStatus::Confirmed, 'requested_for' => '2026-12-19 23:30:00', 'assigned_to' => $field->id]);
    FieldRequest::factory()->create(['type' => FieldRequestType::Parking, 'status' => FieldRequestStatus::Submitted, 'requested_for' => '2026-12-20 00:30:00']);
    FieldRequest::factory()->create(['type' => FieldRequestType::Parking, 'status' => FieldRequestStatus::Cancelled, 'requested_for' => '2026-12-19 10:00:00']);
    FieldRequest::factory()->create(['type' => FieldRequestType::Transit, 'status' => FieldRequestStatus::Draft, 'requested_for' => '2026-12-19 10:00:00']);
    ConvoyEvent::factory()->for($convoy)->create(['type' => ConvoyEventType::LongStop, 'occurred_at' => now()->subHour()]);
    ConvoyEvent::factory()->for($convoy)->create(['type' => ConvoyEventType::GeofenceExit, 'occurred_at' => now()->subDays(3)]);
    ConvoyEvent::factory()->for($convoy)->create(['type' => ConvoyEventType::Arrived, 'occurred_at' => now()]);

    $data = app(DashboardData::class);
    $fleet = confirmedAgent(StaffRole::FleetSupervisor);

    expect(collect($data->stats($field))->pluck('value', 'label')->all())->toBe(['Terrain du jour' => 1])
        ->and($data->assigned($field))->toHaveCount(1)
        ->and(collect($data->requestsByService($field))->pluck('value')->all())->toBe([2, 0, 0, 1])
        ->and($data->recentAlerts($field))->toBeNull()
        ->and(collect($data->stats($fleet))->pluck('value', 'label')->all())->toBe(['Alertes convois' => 2])
        ->and($data->recentAlerts($fleet))->toHaveCount(2)
        ->and($data->assigned($fleet))->toBeEmpty()
        ->and($data->requestsByService($fleet))->toBe([]);

    $this->actingAs($fleet)->get('/admin')->assertOk()->assertSee($convoy->reference);
    $this->actingAs($field)->get('/admin')->assertOk()->assertDontSee($convoy->reference);
});

test('la recherche ne renvoie que les dossiers permis', function () {
    $bsc = BscRequest::factory()->create(['reference' => 'BSC-2026-90001', 'status' => BscStatus::Submitted]);
    $draft = BscRequest::factory()->create(['reference' => 'BSC-2026-90002']);
    $dut = DutDocument::factory()->create(['reference' => 'DUT-2026-90001']);

    $this->actingAs(confirmedAgent(StaffRole::BscOfficer))->get('/admin/recherche?q=2026-9000')
        ->assertOk()->assertSeeHtml('href="'.route('admin.bsc.show', $bsc).'"')->assertDontSee([$dut->reference, $draft->reference]);
    $this->get('/admin/recherche?q=DUT-2026')->assertDontSee($dut->reference)->assertSee('Aucun dossier trouvé');
    $this->get('/admin/recherche?q=%25%25%25')->assertOk()->assertDontSee($bsc->reference);
    $this->get('/admin/recherche?q[]=BSC')->assertOk()->assertSee('Saisissez au moins 3');
    $this->get('/admin/recherche?q='.urlencode('<script>x'))->assertDontSee('<script>x', false);
});

test('la cloche montre les notifications de l’agent et les marque comme lues', function () {
    $agent = confirmedAgent(StaffRole::AccountOfficer);
    $other = confirmedAgent(StaffRole::AccountOfficer);
    $organization = Organization::factory()->create(['legal_name' => 'Structure à vérifier']);
    $agent->notify(new OrganizationToReview($organization));
    $other->notify(new OrganizationToReview($organization));

    $this->actingAs($agent)->get('/admin')->assertSee('Notifications : 1 non lue(s)')->assertSee('Structure à vérifier');
    $this->from('/admin')->post('/admin/mes-notifications/lues')->assertRedirect('/admin');

    expect($agent->unreadNotifications()->count())->toBe(0)->and($other->unreadNotifications()->count())->toBe(1);
});

describe('pièces des chargeurs', function () {
    beforeEach(function () {
        Storage::fake('private');
        Storage::disk('private')->putFileAs('pieces', UploadedFile::fake()->image('scan.png'), 'scan.png');
        Storage::disk('private')->put('pieces/page.html', '<html><script>alert(1)</script></html>');
    });

    test('une pièce s’ouvre par un lien signé, avec le droit de voir le dossier', function () {
        $url = Attachment::fromModel(OrganizationDocument::factory()->create(['path' => 'pieces/scan.png', 'original_name' => 'rccm.png']))->url;

        $this->actingAs(confirmedAgent(StaffRole::AccountOfficer))->get($url)->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(strtok($url, '?'))->assertForbidden();
        $this->get($url.'0')->assertForbidden();

        $this->actingAs(confirmedAgent(StaffRole::BscOfficer))->get($url)->assertNotFound();
        $this->actingAs(User::factory()->inOrganization()->create())->get($url)->assertForbidden();

        $this->travel(Attachment::LINK_MINUTES + 1)->minutes();
        $this->actingAs(confirmedAgent(StaffRole::AccountOfficer))->get($url)->assertForbidden();
    });

    test('un contenu actif est téléchargé, jamais affiché', function () {
        $url = Attachment::fromModel(BscDocument::factory()->create(['path' => 'pieces/page.html', 'original_name' => 'facture.pdf']))->url;

        $response = $this->actingAs(confirmedAgent(StaffRole::BscOfficer))->get($url)->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
        expect($response->headers->get('Content-Disposition'))->toStartWith('attachment');
    });

    test('un fichier absent donne une page introuvable', function () {
        $url = Attachment::fromModel(BscDocument::factory()->create(['path' => 'pieces/absent.pdf']))->url;
        $this->actingAs(confirmedAgent(StaffRole::BscOfficer))->get($url)->assertNotFound();
    });
});

test('une action n’est disponible que si la policy et le cycle de vie le permettent', function () {
    $available = fn (Organization $record) => RecordAction::transition('verify', 'Valider', '/x', $record, 'review', VerificationStatus::Verified, from: [VerificationStatus::Pending])->available;
    $pending = Organization::factory()->create();
    $suspended = Organization::factory()->create(['verification_status' => VerificationStatus::Suspended]);
    $rejected = Organization::factory()->create(['verification_status' => VerificationStatus::Rejected]);

    $this->actingAs(confirmedAgent(StaffRole::AccountOfficer));
    expect($available($pending))->toBeTrue()->and($available($suspended))->toBeFalse()->and($available($rejected))->toBeFalse();

    $this->actingAs(confirmedAgent(StaffRole::Editor));
    expect($available($pending))->toBeFalse();
});

describe('page de démonstration', function () {
    test('elle est absente hors environnement local', function (string $environment) {
        $this->app->detectEnvironment(fn () => $environment);
        $this->actingAs(confirmedAgent(StaffRole::SuperAdmin))->withSession(['_token' => 'jeton']);

        $this->get('/admin/_composants')->assertNotFound();
        $this->post('/admin/_composants', ['_token' => 'jeton', 'reason' => 'x'])->assertNotFound();
    })->with(['production', 'staging', 'testing']);

    test('elle montre les composants, avec les actions permises par la policy', function () {
        $this->app->detectEnvironment(fn () => 'local');

        $this->actingAs(confirmedAgent(StaffRole::AccountOfficer))->get('/admin/_composants')->assertOk()
            ->assertSee('File d’attente')->assertSee('Historique')->assertSee('badge-warning')
            ->assertSeeHtml('data-dialog-open="action-verify"')->assertSeeHtml('data-dialog-open="action-reject"')
            ->assertDontSeeHtml('data-dialog-open="action-suspend"')->assertDontSee('Réactiver');
        $this->actingAs(confirmedAgent(StaffRole::Editor))->get('/admin/_composants')->assertOk()
            ->assertDontSeeHtml('data-dialog-open="action-verify"')->assertSee('Aucune action possible');
    });

    test('un motif vide rouvre la modale avec son message', function () {
        $this->app->detectEnvironment(fn () => 'local');
        $this->actingAs(confirmedAgent(StaffRole::AccountOfficer))->withSession(['_token' => 'jeton']);

        $this->from('/admin/_composants')->post('/admin/_composants', ['_token' => 'jeton', '_action' => 'reject', 'reason' => ''])
            ->assertRedirect('/admin/_composants');
        $html = $this->get('/admin/_composants')->assertSee('Le champ motif est obligatoire.')->getContent();

        expect(substr_count($html, 'data-dialog-auto'))->toBe(1)
            ->and($html)->toMatch('/<dialog id="action-reject"[^>]*data-dialog-auto/');
    });
});
