<?php

use App\Actions\Bsc\GenerateBscPdf;
use App\Actions\Bsc\RequestBscComplement;
use App\Actions\Bsc\TakeBscRequest;
use App\Enums\BscDocumentKind;
use App\Enums\BscStatus;
use App\Enums\GuceStatus;
use App\Enums\OrganizationRole;
use App\Enums\ReviewStatus;
use App\Enums\StaffRole;
use App\Models\ActivityLog;
use App\Models\BscDocument;
use App\Models\BscRequest;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');
    $this->seed(CatalogSeeder::class);
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    asShipper($this->owner);
    $this->key = fn () => ['Idempotency-Key' => (string) Str::uuid()];
});

test('tous les points d’accès refusent un invité', function (string $method, string $path) {
    $this->flushHeaders();
    app('auth')->forgetGuards();
    $bsc = bscAt(BscStatus::Draft, $this->organization);
    $path = strtr($path, ['{bsc}' => $bsc->uuid, '{document}' => $bsc->documents->first()->uuid, '{uuid}' => (string) Str::uuid()]);

    $this->json($method, '/api/v1'.$path)->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
})->with([
    ['GET', '/bsc'], ['POST', '/bsc'], ['GET', '/bsc/{bsc}'], ['PATCH', '/bsc/{bsc}'], ['POST', '/bsc/{bsc}/submit'], ['POST', '/bsc/{bsc}/cancel'], ['POST', '/bsc/{bsc}/duplicate'],
    ['POST', '/bsc/{bsc}/documents'], ['GET', '/bsc/{bsc}/documents/{document}/download'], ['DELETE', '/bsc/{bsc}/documents/{document}'],
    ['GET', '/bsc/{bsc}/history'], ['GET', '/bsc/{bsc}/pdf'], ['GET', '/bsc/{bsc}/pdf/download'],
    ['POST', '/payments'], ['GET', '/payments/{uuid}'], ['GET', '/payments/{uuid}/receipt'], ['GET', '/payments/{uuid}/receipt/download'],
    ['GET', '/dashboard'], ['GET', '/search'],
]);

test('un dossier d’une autre structure n’existe pas, quel que soit le point d’accès', function () {
    $bsc = bscAt(BscStatus::Validated, $this->organization);
    $document = $bsc->documents->first();
    $links = [
        'document' => url()->temporarySignedRoute('api.v1.bsc.documents.download', now()->addMinute(), ['bsc' => $bsc->uuid, 'document' => $document->uuid]),
        'pdf' => url()->temporarySignedRoute('api.v1.bsc.pdf.download', now()->addMinute(), ['bsc' => $bsc->uuid]),
    ];
    $stranger = User::factory()->inOrganization()->create();
    asShipper($stranger);
    $base = "/api/v1/bsc/{$bsc->uuid}";

    foreach ([
        fn () => $this->getJson($base), fn () => $this->patchJson($base, ['eta' => 'faux']), fn () => $this->postJson("{$base}/submit"),
        fn () => $this->postJson("{$base}/cancel"), fn () => $this->postJson("{$base}/duplicate"), fn () => $this->postJson("{$base}/documents"), fn () => $this->deleteJson("{$base}/documents/{$document->uuid}"),
        fn () => $this->getJson("{$base}/history"), fn () => $this->getJson("{$base}/pdf"), fn () => $this->getJson($links['document']), fn () => $this->getJson($links['pdf']),
    ] as $call) {
        $call()->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    $this->getJson('/api/v1/bsc')->assertOk()->assertJsonCount(0, 'data');

    // La pièce d'un autre dossier, par l'adresse du sien.
    $own = bscAt(BscStatus::Draft, $stranger->currentOrganization());
    $this->deleteJson("/api/v1/bsc/{$own->uuid}/documents/{$document->uuid}")->assertNotFound();
    expect($document->fresh())->not->toBeNull();
});

test('un e-mail non vérifié ou un agent de l’OIC n’entre pas', function () {
    asShipper(User::factory()->unverified()->inOrganization($this->organization)->create());
    $this->getJson('/api/v1/bsc')->assertForbidden()->assertJsonPath('code', 'auth.unverified');
    asShipper(User::factory()->staff(StaffRole::BscOfficer)->create());
    $this->getJson('/api/v1/bsc')->assertUnauthorized();
});

test('créer un brouillon vide ou partiel ; les champs réservés à l’OIC sont ignorés', function () {
    $this->postJson('/api/v1/bsc')->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonMissingPath('data.id');

    $response = $this->postJson('/api/v1/bsc', [
        'vessel_name' => 'Navire', 'port_of_loading' => 'beanr',
        'status' => 'validated', 'amount_xof' => 1, 'fee_decision' => 'waived', 'organization_id' => 999, 'guce_reference' => 'X', 'assigned_to' => 1,
    ])->assertCreated()
        ->assertJsonPath('data.route.port_of_loading', 'BEANR')->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.amount_xof', null)->assertJsonPath('data.fee_decision', null)->assertJsonPath('data.guce', null)
        ->assertJsonPath('data.missing_documents', ['bill_of_lading', 'commercial_invoice'])
        ->assertJsonPath('data.required_documents.unspecified', ['[Autres pièces à confirmer par l’OIC]'])
        ->assertJsonPath('data.actions', ['can_edit' => true, 'can_submit' => true, 'can_cancel' => true, 'can_pay' => false, 'can_download_pdf' => false, 'can_duplicate' => false]);

    expect($response->json('data.missing_fields'))->toContain('eta')->not->toContain('vessel_name')
        ->and(BscRequest::query()->latest('id')->first())->organization_id->toBe($this->organization->id)->assigned_to->toBeNull()
        ->and(ActivityLog::query()->where('action', 'bsc_request.created')->first()->channel->value)->toBe('api');

    $this->postJson('/api/v1/bsc', ['hs_code' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('hs_code');
});

test('client_uuid évite les doublons après une reprise hors connexion', function () {
    $uuid = (string) Str::uuid();
    $first = $this->postJson('/api/v1/bsc', ['client_uuid' => $uuid, 'vessel_name' => 'A'])->assertCreated()->json('data.uuid');
    $this->postJson('/api/v1/bsc', ['client_uuid' => strtoupper($uuid), 'vessel_name' => 'B'])->assertOk()
        ->assertJsonPath('data.uuid', $first)->assertJsonPath('data.route.vessel_name', 'A');
    $this->postJson('/api/v1/bsc', ['client_uuid' => 'x'])->assertUnprocessable();

    // Propre à chaque structure.
    asShipper(User::factory()->inOrganization()->create());
    $this->postJson('/api/v1/bsc', ['client_uuid' => $uuid])->assertCreated();
    expect(BscRequest::query()->where('client_uuid', $uuid)->count())->toBe(2);
});

test('modifier quelques champs, en effacer un, puis être refusé après l’envoi', function () {
    $bsc = bscAt(BscStatus::Draft, $this->organization);
    $url = "/api/v1/bsc/{$bsc->uuid}";

    $this->patchJson($url, ['vessel_name' => 'Nouveau', 'containers_count' => null])->assertOk()
        ->assertJsonPath('data.route.vessel_name', 'Nouveau')->assertJsonPath('data.goods.containers_count', null)->assertJsonPath('data.goods.hs_code', '8708.99');
    $this->patchJson($url, ['eta' => 'demain'])->assertUnprocessable()->assertJsonValidationErrors('eta');

    $bsc->forceFill(['status' => BscStatus::Submitted])->save();
    $this->patchJson($url, ['vessel_name' => 'Trop tard'])->assertConflict()->assertJsonPath('code', 'bsc.not_editable');
    expect($bsc->fresh()->vessel_name)->toBe('Nouveau');
});

test('soumettre : clé obligatoire, contrôle complet, rejeu et seconde soumission', function () {
    $bsc = bscAt(BscStatus::Draft, $this->organization, ['vessel_name' => null], ReviewStatus::Pending);
    $bsc->documents->last()->delete();
    $url = "/api/v1/bsc/{$bsc->uuid}";

    $this->postJson("{$url}/submit")->assertBadRequest()->assertJsonPath('code', 'idempotency.key_required');
    $this->postJson("{$url}/submit", headers: ($this->key)())->assertUnprocessable()->assertJsonPath('code', 'validation.failed')
        ->assertJsonValidationErrors(['vessel_name', 'documents'])->assertJsonPath('errors.documents', ['Pièce à joindre : Facture commerciale.']);

    $this->patchJson($url, ['vessel_name' => 'Navire'])->assertOk();
    $this->post("{$url}/documents", ['kind' => 'commercial_invoice', 'file' => uploadOf('facture.pdf')])->assertCreated();

    $key = ($this->key)();
    $this->postJson("{$url}/submit", headers: $key)->assertOk()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.actions.can_edit', false);
    $this->postJson("{$url}/submit", headers: $key)->assertOk()->assertHeader('Idempotency-Replayed', 'true');
    $this->postJson("{$url}/submit", headers: ($this->key)())->assertConflict()->assertJsonPath('code', 'bsc.invalid_transition');
    expect($bsc->statusHistories()->count())->toBe(1);
});

test('un simple agent de la structure prépare, mais n’envoie pas', function () {
    $bsc = bscAt(BscStatus::Draft, $this->organization);
    asShipper(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());

    $this->getJson("/api/v1/bsc/{$bsc->uuid}")->assertOk()->assertJsonPath('data.actions.can_edit', true)->assertJsonPath('data.actions.can_submit', false);
    $this->postJson("/api/v1/bsc/{$bsc->uuid}/submit", headers: ($this->key)())->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    $this->patchJson("/api/v1/bsc/{$bsc->uuid}", ['vessel_name' => 'Ok'])->assertOk();

    $incomplete = bscAt(BscStatus::Incomplete, $this->organization);
    $this->postJson("/api/v1/bsc/{$incomplete->uuid}/cancel")->assertForbidden();
});

test('une structure non vérifiée ne soumet pas ; suspendue, elle ne crée rien', function () {
    $bsc = bscAt(BscStatus::Draft, $this->organization);
    $this->organization->forceFill(['verification_status' => 'pending'])->save();
    $this->postJson("/api/v1/bsc/{$bsc->uuid}/submit", headers: ($this->key)())->assertForbidden();
    $this->postJson('/api/v1/bsc')->assertCreated();

    $this->organization->forceFill(['verification_status' => 'suspended'])->save();
    asShipper($this->owner->fresh());
    $this->postJson('/api/v1/bsc')->assertForbidden();
    $this->getJson("/api/v1/bsc/{$bsc->uuid}")->assertOk()->assertJsonPath('data.actions.can_edit', false);
});

test('annuler un brouillon, pas un dossier en traitement', function () {
    $this->postJson('/api/v1/bsc/'.bscAt(BscStatus::Draft, $this->organization)->uuid.'/cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson('/api/v1/bsc/'.bscAt(BscStatus::InReview, $this->organization)->uuid.'/cancel')->assertConflict()->assertJsonPath('code', 'bsc.invalid_transition');
});

test('joindre, télécharger et retirer une pièce', function () {
    $bsc = BscRequest::factory()->for($this->organization)->create();
    $url = "/api/v1/bsc/{$bsc->uuid}/documents";

    $response = $this->post($url, ['kind' => 'bill_of_lading', 'file' => uploadOf('..\\..\\Côte d’Ivoire <b>"x"</b>.PDF')])->assertCreated()
        ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.mime_type', 'application/pdf')->assertJsonPath('data.actions.can_delete', true)
        ->assertJsonMissingPath('data.path');
    $document = BscDocument::query()->sole();
    expect($response->json('data.name'))->toBe('b.pdf')
        ->and($document->path)->toMatch('~^bsc/'.$bsc->uuid.'/[0-9a-f-]{36}\.pdf$~');
    Storage::disk('private')->assertExists($document->path);

    $link = $response->json('data.download_url');
    $download = $this->get($link)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
    expect($download->streamedContent())->toBe(PDF_BYTES)->and($download->headers->get('Content-Disposition'))->toStartWith('attachment');

    $this->getJson(Str::before($link, '?'))->assertForbidden(); // sans signature
    $this->travel(16)->minutes();
    $this->getJson($link)->assertForbidden(); // expirée
    $this->travelBack();

    $this->deleteJson("{$url}/{$document->uuid}")->assertNoContent();
    $this->getJson($link)->assertNotFound();
    expect($bsc->documents()->count())->toBe(0)->and(BscDocument::withTrashed()->count())->toBe(1);
});

test('le type réel du fichier est contrôlé', function (string $name, string $bytes, string $announced, bool $accepted) {
    $bsc = BscRequest::factory()->for($this->organization)->create();
    $response = $this->post("/api/v1/bsc/{$bsc->uuid}/documents", ['kind' => 'other', 'file' => uploadOf($name, $bytes, $announced)]);

    $accepted ? $response->assertCreated() : $response->assertUnprocessable()->assertJsonValidationErrors('file');
    expect(count(Storage::disk('private')->allFiles()))->toBe($accepted ? 1 : 0);
})->with([
    'PNG' => ['scan.png', fn () => pngBytes(), 'image/png', true],
    'PHP déguisé en PDF' => ['facture.pdf', '<?php echo 1;', 'application/pdf', false],
    'HTML déguisé en JPG' => ['photo.jpg', '<html><script>alert(1)</script></html>', 'image/jpeg', false],
    'PNG nommé .pdf' => ['scan.pdf', fn () => pngBytes(), 'application/pdf', false],
    'PDF nommé .php' => ['facture.php', PDF_BYTES, 'application/pdf', false],
    'PNG tronqué' => ['scan.png', "\x89PNG\r\n\x1a\n", 'image/png', false],
    'vide' => ['vide.pdf', '', 'application/pdf', false],
]);

test('taille, type de pièce, nombre de pièces et pièce acceptée', function () {
    $bsc = bscAt(BscStatus::Incomplete, $this->organization);
    $url = "/api/v1/bsc/{$bsc->uuid}/documents";

    $this->post($url, ['kind' => 'other', 'file' => uploadOf('gros.pdf', PDF_BYTES.str_repeat('0', 10240 * 1024))])->assertUnprocessable()->assertJsonValidationErrors('file');
    $this->postJson($url, ['kind' => 'passeport'])->assertUnprocessable()->assertJsonValidationErrors(['kind', 'file']);
    $this->deleteJson("{$url}/{$bsc->documents->first()->uuid}")->assertConflict()->assertJsonPath('code', 'bsc.document_locked');

    config(['portail.bsc.max_documents' => 2]);
    $this->post($url, ['kind' => 'other', 'file' => uploadOf('a.pdf')])->assertConflict()->assertJsonPath('code', 'bsc.too_many_documents');

    $bsc->forceFill(['status' => BscStatus::InReview])->save();
    $this->post($url, ['kind' => 'other', 'file' => uploadOf('a.pdf')])->assertConflict()->assertJsonPath('code', 'bsc.not_editable');
    $this->deleteJson("{$url}/{$bsc->documents->first()->uuid}")->assertConflict();
    expect(count(Storage::disk('private')->allFiles()))->toBe(2);
});

test('liste : filtres, recherche, tri, pagination et nombre de requêtes', function () {
    foreach ([[BscStatus::Draft, 'Riz'], [BscStatus::Submitted, 'Ciment 100%'], [BscStatus::Validated, 'Riz brisé']] as $i => [$status, $goods]) {
        bscAt($status, $this->organization, ['goods_description' => $goods, 'created_at' => now()->addMinutes($i), 'reference' => "BSC-2030-0000{$i}"]);
    }
    $references = fn (string $query) => collect($this->getJson('/api/v1/bsc?'.$query)->assertOk()->json('data'))->pluck('reference')->map(fn ($r) => substr($r, -1))->implode('');

    expect($references(''))->toBe('210')->and($references('sort=created_at'))->toBe('012')
        ->and($references('filter[status]=draft,submitted'))->toBe('10')->and($references('filter[q]=riz'))->toBe('20')
        ->and($references('filter[q]=%25'))->toBe('210')->and($references('filter[q]=00001'))->toBe('1');

    $page = $this->getJson('/api/v1/bsc?page[size]=2&page[number]=1&sort=created_at&filter[status]=draft,submitted,validated')->assertOk()->assertJsonPath('meta.total', 3)->assertJsonPath('meta.per_page', 2);
    $next = $this->getJson($page->json('links.next'))->assertOk()->assertJsonCount(1, 'data');
    expect(substr($next->json('data.0.reference'), -1))->toBe('2');
    $this->getJson('/api/v1/bsc?page=2')->assertOk()->assertJsonCount(0, 'data');

    foreach (['filter[status]=autre', 'sort=organization_id', 'page[size]=101', 'page=0', 'filter=x'] as $bad) {
        $this->getJson('/api/v1/bsc?'.$bad)->assertUnprocessable();
    }

    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        asShipper($this->owner->fresh());
        $this->getJson('/api/v1/bsc')->assertOk();

        return count(DB::getQueryLog());
    };
    $few = $count();
    foreach (range(1, 5) as $i) {
        bscAt(BscStatus::Draft, $this->organization);
    }
    expect($count())->toBe($few);
});

test('historique : origine du changement, jamais le nom de l’agent', function () {
    $officer = User::factory()->staff(StaffRole::BscOfficer)->create(['name' => 'Agent Secret']);
    $bsc = bscAt(BscStatus::Draft, $this->organization);
    $this->postJson("/api/v1/bsc/{$bsc->uuid}/submit", headers: ($this->key)())->assertOk();
    app(TakeBscRequest::class)->handle($bsc, $officer);
    app(RequestBscComplement::class)->handle($bsc, $officer, 'Facture illisible');

    $this->getJson("/api/v1/bsc/{$bsc->uuid}/history")->assertOk()->assertJsonCount(3, 'data')->assertDontSee('Agent Secret')
        ->assertJsonPath('data.0.to', 'incomplete')->assertJsonPath('data.0.to_label', 'À compléter')->assertJsonPath('data.0.by', 'oic')->assertJsonPath('data.0.comment', 'Facture illisible')
        ->assertJsonPath('data.2.by', 'shipper');
    $this->getJson("/api/v1/bsc/{$bsc->uuid}")->assertJsonPath('data.complement_reason', 'Facture illisible')->assertDontSee('Agent Secret');
});

test('PDF : refusé avant la validation, en préparation, puis téléchargeable', function () {
    foreach (BscStatus::cases() as $status) {
        if ($status !== BscStatus::Validated) {
            $bsc = bscAt($status, $this->organization, ['pdf_path' => 'bsc/fuite.pdf']);
            $this->getJson("/api/v1/bsc/{$bsc->uuid}/pdf")->assertConflict()->assertJsonPath('code', 'bsc.not_validated');
            $this->getJson(url()->temporarySignedRoute('api.v1.bsc.pdf.download', now()->addMinute(), ['bsc' => $bsc->uuid]))->assertConflict();
        }
    }

    $bsc = bscAt(BscStatus::Validated, $this->organization);
    $this->getJson("/api/v1/bsc/{$bsc->uuid}/pdf")->assertConflict()->assertJsonPath('code', 'bsc.pdf_pending')->assertJsonPath('retry_after', 30);

    app(GenerateBscPdf::class)->handle($bsc);
    $link = $this->getJson("/api/v1/bsc/{$bsc->uuid}/pdf")->assertOk()->json('data.download_url');
    $this->get($link)->assertOk()->assertDownload($bsc->reference.'.pdf');
    $this->getJson(Str::before($link, '?'))->assertForbidden();
});

test('les libellés suivent la langue demandée', function () {
    $bsc = bscAt(BscStatus::Incomplete, $this->organization);
    $this->getJson("/api/v1/bsc/{$bsc->uuid}", ['Accept-Language' => 'en'])->assertJsonPath('data.status_label', __('enums.bsc_status.incomplete', locale: 'en'))
        ->assertJsonPath('data.documents.0.kind_label', BscDocumentKind::BillOfLading->label());
});

test('un échec de transmission au GUCE se lit « en cours » pour le chargeur', function () {
    $bsc = bscAt(BscStatus::Validated, $this->organization, ['guce_status' => GuceStatus::Failed]);

    $this->getJson("/api/v1/bsc/{$bsc->uuid}")->assertOk()
        ->assertJsonPath('data.guce', ['status' => 'pending', 'status_label' => 'Transmission en cours', 'reference' => null]);
    expect($bsc->fresh()->guce_status)->toBe(GuceStatus::Failed);

    foreach ([GuceStatus::Pending, GuceStatus::Simulated, GuceStatus::Sent] as $status) {
        $bsc->forceFill(['guce_status' => $status])->save();
        $this->getJson("/api/v1/bsc/{$bsc->uuid}")->assertJsonPath('data.guce.status', $status->value);
    }
});

test('refaire une demande refusée : un seul brouillon par client_uuid', function () {
    $bsc = bscAt(BscStatus::Rejected, $this->organization, ['eta' => now()->addMonth()]);
    $this->getJson("/api/v1/bsc/{$bsc->uuid}")->assertJsonPath('data.actions.can_duplicate', true);
    $key = (string) Str::uuid();

    $draft = $this->postJson("/api/v1/bsc/{$bsc->uuid}/duplicate", ['client_uuid' => $key])->assertCreated()
        ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.client_uuid', $key)->assertJsonPath('data.route.vessel_name', 'Navire de test')
        ->assertJsonPath('data.missing_fields', [])->assertJsonPath('data.missing_documents', ['bill_of_lading', 'commercial_invoice'])
        ->assertJsonPath('data.actions.can_duplicate', false)->json('data.uuid');
    $this->postJson("/api/v1/bsc/{$bsc->uuid}/duplicate", ['client_uuid' => strtoupper($key)])->assertOk()->assertJsonPath('data.uuid', $draft);
    expect($draft)->not->toBe($bsc->uuid)->and($this->organization->bscRequests()->count())->toBe(2);

    foreach ([[], ['client_uuid' => 'x']] as $body) {
        $this->postJson("/api/v1/bsc/{$bsc->uuid}/duplicate", $body)->assertUnprocessable()->assertJsonValidationErrors('client_uuid');
    }
});

test('seule une demande refusée se refait', function (BscStatus $status) {
    $bsc = bscAt($status, $this->organization);

    $this->postJson("/api/v1/bsc/{$bsc->uuid}/duplicate", ['client_uuid' => (string) Str::uuid()])->assertConflict()
        ->assertJsonPath('code', 'bsc.not_rejected')
        ->assertJsonPath('message', "Ce BSC est au statut « {$status->label()} » : seule une demande refusée peut être refaite.");
    $this->getJson("/api/v1/bsc/{$bsc->uuid}")->assertJsonPath('data.actions.can_duplicate', false);
    expect(BscRequest::query()->count())->toBe(1);
})->with(array_filter(BscStatus::cases(), fn (BscStatus $status) => $status !== BscStatus::Rejected));
