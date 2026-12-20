<?php

use App\Actions\Dut\CancelDutDocument;
use App\Enums\BscStatus;
use App\Enums\ConvoyStatus;
use App\Enums\DutStatus;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Jobs\Dut\GenerateDutPdfJob;
use App\Models\Convoy;
use App\Models\DutDocument;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Dut\DutStatusUpdated;
use App\Support\Dut\DutQrCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Notification::fake();
    Storage::fake('private');
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Structure Exemple']);
    $this->member = User::factory()->inOrganization($this->organization, OrganizationRole::Owner)->create();
});

function dutOfficer(): User
{
    test()->actingAs($officer = confirmedAgent(StaffRole::DutOfficer));

    return $officer;
}

/** DUT de la structure du test. */
function ownDut(DutStatus $status = DutStatus::Issued, array $data = []): DutDocument
{
    return dutAt($status, test()->organization, $data);
}

/** @return list<string> références de la liste, dans l'ordre de la page */
function dutList(string $query = ''): array
{
    preg_match_all('/<th scope="row".*?>\s*(DUT-[\w-]+)\s*<\/a>/s', test()->get('/admin/dut'.$query)->assertOk()->getContent(), $matches);

    return $matches[1];
}

test('seul un gestionnaire DUT ouvre le module et annule', function (?StaffRole $role) {
    $dut = ownDut();
    $this->actingAs($role ? confirmedAgent($role) : $this->member);

    foreach (['index', 'show', 'document'] as $page) {
        $this->get(route("admin.dut.$page", $page === 'index' ? [] : $dut))->assertForbidden();
    }
    $this->post(route('admin.dut.cancel', $dut), ['reason' => 'Motif'])->assertForbidden();
    $this->post(route('admin.dut.pdf.retry', $dut))->assertForbidden();
    expect($dut->fresh()->status)->toBe(DutStatus::Issued);
})->with([...collect(StaffRole::cases())->reject(fn ($role) => in_array($role, [StaffRole::SuperAdmin, StaffRole::DutOfficer], true))->mapWithKeys(fn ($role) => [$role->value => [$role]])->all(), 'chargeur' => [null]]);

test('la liste montre les DUT émis, les plus récents en tête, sans badge à traiter', function () {
    ownDut(data: ['reference' => 'DUT-ANCIEN', 'issued_at' => now()->subDays(9), 'departure_at' => now()->addDay()]);
    ownDut(DutStatus::Delivered, ['reference' => 'DUT-RECENT', 'issued_at' => now()->subDay(), 'departure_at' => now()]);
    $this->actingAs(confirmedAgent(StaffRole::SuperAdmin));

    expect(dutList())->toBe(['DUT-RECENT', 'DUT-ANCIEN'])
        ->and(dutList('?tri=issued_at&sens=asc'))->toBe(['DUT-ANCIEN', 'DUT-RECENT'])
        ->and(dutList('?tri=departure_at&sens=desc'))->toBe(['DUT-ANCIEN', 'DUT-RECENT'])
        ->and(dutList('?statut=delivered'))->toBe(['DUT-RECENT'])
        ->and(dutList('?statut=draft&tri=mot&q[]=x&du[]=y'))->toHaveCount(2);
    $this->get('/admin')->assertSeeHtml('href="'.route('admin.dut.index').'"')->assertDontSeeHtml('data-queue="dut"');
    $this->get('/admin/dut?q=introuvable')->assertSee('Aucun DUT ne correspond à ces critères.');
});

test('la recherche trouve une immatriculation, une référence, un trajet ou une structure', function (string $term, array $expected) {
    ownDut(data: ['reference' => 'DUT-UN', 'tractor_plate' => '1234 AB 01', 'trailer_plate' => '99-ZZ-07', 'carrier_name' => 'Rapide', 'destination' => 'Man']);
    dutAt(DutStatus::Issued, Organization::factory()->create(['legal_name' => 'Négoce_Sud']), ['reference' => 'DUT-DEUX', 'tractor_plate' => '5678-CD-01', 'trailer_plate' => null]);
    dutOfficer();

    expect(dutList('?q='.urlencode($term)))->toBe($expected);
})->with([
    'plaque sans espaces' => ['1234ab01', ['DUT-UN']],
    'plaque avec tirets' => ['1234-AB-01', ['DUT-UN']],
    'plaque avec espaces' => ['5678 CD 01', ['DUT-DEUX']],
    'remorque' => ['99 zz 07', ['DUT-UN']],
    'référence' => ['dut-deux', ['DUT-DEUX']],
    'transporteur' => ['rapide', ['DUT-UN']],
    'destination' => ['Man', ['DUT-UN']],
    'structure' => ['Négoce', ['DUT-DEUX']],
    'caractère spécial seul' => ['_', ['DUT-DEUX']],
]);

test('la période d’émission comprend ses deux jours', function () {
    foreach (['10 23:59', '11 00:00', '12 23:59', '13 00:00'] as $index => $date) {
        ownDut(data: ['reference' => "DUT-$index", 'issued_at' => "2026-12-$date:00"]);
    }
    dutOfficer();

    expect(dutList('?du=2026-12-11&au=2026-12-12'))->toBe(['DUT-2', 'DUT-1'])
        ->and(dutList('?du=2026-12-13'))->toBe(['DUT-3'])
        ->and(dutList('?au=2026-12-10'))->toBe(['DUT-0'])
        ->and(dutList('?du=2026-02-31&au=hier'))->toHaveCount(4);
    $this->get('/admin/dut?du=2026-12-11&au=2026-12-12')->assertViewHas('counts', ['issued' => 2]);
});

test('un brouillon est introuvable, même annulé avant son émission', function (DutStatus $status) {
    $dut = ownDut($status);
    dutOfficer();

    expect(dutList())->toBe([])->and(dutList('?q='.$dut->reference))->toBe([]);
    $this->get(route('admin.dut.show', $dut))->assertNotFound();
    $this->get(route('admin.dut.document', $dut))->assertNotFound();
    $this->post(route('admin.dut.cancel', $dut), ['reason' => 'Motif'])->assertNotFound();
    $this->post(route('admin.dut.pdf.retry', $dut))->assertNotFound();
    $this->get('/admin/recherche?q='.$dut->reference)->assertSee('Aucun dossier trouvé');
    expect($dut->fresh()->status)->toBe($status);
})->with([DutStatus::Draft, DutStatus::Cancelled]);

test('la recherche globale mène à la fiche par l’immatriculation, pour le seul gestionnaire DUT', function () {
    $dut = ownDut();

    dutOfficer();
    $this->get('/admin/recherche?q=1234AB01')->assertSeeHtml('href="'.route('admin.dut.show', $dut).'"')->assertSee('1234 AB 01 · 5678 CD 01');
    $this->actingAs(confirmedAgent(StaffRole::BscOfficer))->get('/admin/recherche?q=1234AB01')->assertDontSee($dut->reference);
});

test('la fiche montre le transport, les dossiers liés et le QR code', function () {
    $bsc = bscAt(BscStatus::Submitted, $this->organization);
    $convoy = Convoy::factory()->create(['status' => ConvoyStatus::EnRoute]);
    $dut = ownDut(data: ['bsc_request_id' => $bsc->id, 'convoy_id' => $convoy->id, 'departure_at' => '2026-12-22 00:00:00']);
    $officer = dutOfficer();

    $this->get(route('admin.dut.show', $dut))->assertOk()
        ->assertSee(['Transporteur de test', '1234 AB 01', '5678 CD 01', 'Chauffeur de test', '+225 07 00 00 00 00', 'PERMIS-TEST', 'Ciment en sacs', "28\u{202F}000 kg", 'Structure Exemple', $bsc->reference, $convoy->reference, 'ce code indique que le document est valable'])
        ->assertDontSee('22/12/2026 00:00') // saisi sans heure
        ->assertSeeHtml('src="'.DutQrCode::dataUri($dut).'"')
        ->assertSeeHtml('href="'.$dut->verificationUrl().'" target="_blank"')
        ->assertDontSeeHtml('href="'.route('admin.organizations.show', $this->organization).'"')
        ->assertDontSeeHtml('href="'.route('admin.bsc.show', $bsc).'"');

    $officer->staffRoles()->createMany([['role' => StaffRole::AccountOfficer], ['role' => StaffRole::BscOfficer]]);
    $this->actingAs($officer->fresh())->get(route('admin.dut.show', $dut))
        ->assertSeeHtml('href="'.route('admin.organizations.show', $this->organization).'"')
        ->assertSeeHtml('href="'.route('admin.bsc.show', $bsc).'"');
});

test('un DUT émis est annulé avec un motif, transmis à tous les membres', function () {
    $colleague = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    $dut = ownDut();
    dutOfficer();
    $page = route('admin.dut.show', $dut);

    $this->get($page)->assertSee(['L’annulation est définitive', 'à tous les membres actifs de la structure'])->assertSeeHtml('data-dialog-open="action-cancel"');
    $this->post(route('admin.dut.cancel', $dut), ['reason' => 'Camion en panne'])->assertRedirect($page)->assertSessionHas('success');

    expect($dut->fresh())->status->toBe(DutStatus::Cancelled)->cancellation_reason->toBe('Camion en panne');
    Notification::assertSentTo([$this->member, $colleague], DutStatusUpdated::class, fn ($notification) => $notification->reason === 'Camion en panne');
    $this->get($page)->assertSee(['DUT annulé par l’OIC', 'Motif : Camion en panne', 'ce code indique que le document n’est pas valable'])
        ->assertDontSeeHtml('data-dialog-open="action-cancel"');
});

test('une annulation sans motif est refusée, et la modale se rouvre', function () {
    $dut = ownDut();
    dutOfficer();
    $page = route('admin.dut.show', $dut);

    $this->from($page)->post(route('admin.dut.cancel', $dut), ['reason' => '  ', '_action' => 'cancel'])->assertRedirect($page);
    expect($dut->fresh()->status)->toBe(DutStatus::Issued)
        ->and($this->get($page)->assertSee('Le champ motif est obligatoire.')->getContent())->toMatch('/<dialog id="action-cancel"[^>]*data-dialog-auto/');
    Notification::assertNothingSent();
});

test('un DUT parti, livré ou déjà annulé ne s’annule plus', function (DutStatus $status, string $text) {
    $dut = ownDut($status, ['issued_at' => now()]);
    dutOfficer();

    $this->get(route('admin.dut.show', $dut))->assertSee($text)->assertDontSeeHtml('data-dialog-open="action-cancel"');
    $this->post(route('admin.dut.cancel', $dut), ['reason' => 'Motif'])->assertRedirect(route('admin.dut.show', $dut))->assertSessionHas('error');
    expect($dut->fresh())->status->toBe($status)->cancellation_reason->toBeNull();
    Notification::assertNothingSent();
})->with([
    [DutStatus::InTransit, 'Le camion est parti'],
    [DutStatus::Delivered, 'Le transport est terminé'],
    [DutStatus::Cancelled, 'Ce DUT est annulé.'],
]);

test('un DUT annulé par le chargeur après l’émission reste consultable', function (array $data) {
    $dut = ownDut(data: $data);
    app(CancelDutDocument::class)->handle($dut, $this->member);
    dutOfficer();

    $this->get(route('admin.dut.show', $dut))->assertOk()->assertSee('DUT annulé par le chargeur');
})->with(['émis' => [[]], 'émis avant la colonne issued_at' => [['issued_at' => null]]]);

test('le PDF se relance seulement s’il manque', function () {
    Queue::fake();
    $dut = ownDut(data: ['pdf_path' => 'dut/document.pdf']);
    $dut->logActivity('dut_document.pdf_failed');
    dutOfficer();
    $page = route('admin.dut.show', $dut);

    $this->get($page)->assertSee(['La préparation a échoué.', 'Relancer la préparation du PDF'])->assertDontSee('Télécharger le DUT');
    $this->get(route('admin.dut.document', $dut))->assertNotFound();
    $this->post(route('admin.dut.pdf.retry', $dut))->assertRedirect($page)->assertSessionHas('success');
    Queue::assertPushed(GenerateDutPdfJob::class, 1);

    Storage::disk('private')->put('dut/document.pdf', 'contenu');
    $this->get($page)->assertSee('Télécharger le DUT')->assertDontSee('Relancer la préparation du PDF');
    $this->get(route('admin.dut.document', $dut))->assertDownload($dut->reference.'.pdf');
    $this->post(route('admin.dut.pdf.retry', $dut))->assertRedirect($page)->assertSessionHas('info');
    Queue::assertPushed(GenerateDutPdfJob::class, 1);
});

test('le PDF d’un DUT annulé n’est ni fourni ni relancé', function () {
    Queue::fake();
    Storage::disk('private')->put('dut/document.pdf', 'contenu');
    $dut = ownDut(DutStatus::Cancelled, ['issued_at' => now(), 'pdf_path' => 'dut/document.pdf']);
    dutOfficer();

    $this->get(route('admin.dut.show', $dut))->assertDontSee(['Télécharger le DUT', 'Relancer la préparation du PDF']);
    $this->get(route('admin.dut.document', $dut))->assertNotFound();
    $this->post(route('admin.dut.pdf.retry', $dut))->assertSessionHas('error');
    Queue::assertNothingPushed();
});
