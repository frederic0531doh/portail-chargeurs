<?php

use App\Enums\BscFeeDecision;
use App\Enums\BscStatus;
use App\Enums\GuceStatus;
use App\Enums\OrganizationRole;
use App\Enums\PaymentStatus;
use App\Enums\ReviewStatus;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Portail\Support\UploadLimit;
use App\Models\BscRequest;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\Bsc\BscStatusUpdated;
use App\Support\Bsc\BscFields;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const BSC_URL = 'http://localhost/espace/bsc';
const BSC_URL_EN = 'http://localhost/en/espace/bsc';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-19 10:42:00');
    Storage::fake('private');
    $this->seed(CatalogSeeder::class);
    $this->organization = Organization::factory()->verified()->create();
    $this->user = User::factory()->inOrganization($this->organization)->create();
    $this->actingAs($this->user);

    $this->at = fn (BscStatus $status, array $data = [], ReviewStatus $documents = ReviewStatus::Pending) => bscAt($status, $this->organization, $data, $documents);
    $this->draft = fn (array $data = []) => BscRequest::factory()->for($this->organization)->create()->forceFill($data);
    $this->as = fn (OrganizationRole $role) => $this->actingAs(User::factory()->inOrganization($this->organization, $role)->create());
    /** Saisie telle que l'envoie le formulaire. */
    $this->form = fn (int $step, array $data = []) => [...collect(bscInput(['container_numbers' => "mscu 482193-0\r\n\r\nMSCU 482207-4", 'gross_weight_kg' => "38\u{00A0}400,5", 'fob_value' => '96 500']))
        ->only(BscFields::STEPS[$step])->all(), ...$data];
    /** Formulaire d'une nouvelle demande, avec la structure affichée. */
    $this->new = fn (array $data = []) => ($this->form)(1, ['organization' => $this->organization->uuid, ...$data]);
    /** Adresse d'un lien de la page, d'après son début. */
    $this->link = function (string $page, string $start) {
        preg_match('~href="('.preg_quote($start, '~').'[^"]*)"~', $this->get($page)->assertOk()->getContent(), $found);

        return html_entity_decode($found[1] ?? '');
    };
});

test('parcours complet : saisie, pièces, vérification et envoi', function (string $base) {
    $this->get($base.'/nouveau')->assertOk()->assertDontSee('portail.');
    $this->assertDatabaseCount('bsc_requests', 0);

    $this->post($base.'/nouveau', [...($this->new)(), 'cle' => (string) Str::uuid(), 'suite' => 'continuer'])
        ->assertRedirect($base.'/'.($bsc = BscRequest::sole())->uuid.'/etape/2');
    expect($bsc)->status->toBe(BscStatus::Draft)->vessel_name->toBe('Navire de test')->organization_id->toBe($this->organization->id)->created_by->toBe($this->user->id);

    $step = fn (int $number) => "{$base}/{$bsc->uuid}/etape/{$number}";
    $this->get($step(2))->assertOk()->assertSee($bsc->reference)->assertSee('(BEANR)')->assertDontSee('portail.');
    $this->put($step(2), [...($this->form)(2), 'suite' => 'continuer'])->assertRedirect($step(3));
    expect($bsc->refresh())->gross_weight_kg->toBe('38400.50')->container_numbers->toBe(['MSCU 482193-0', 'MSCU 482207-4']);

    $this->get($step(5))->assertSee($step(3))->assertDontSee('/envoi"', false); // pièces manquantes : pas de bouton d'envoi
    $this->post("{$base}/{$bsc->uuid}/pieces", ['kind' => 'bill_of_lading', 'file' => uploadOf('connaissement.pdf'), 'suite' => 'joindre'])->assertRedirect($step(3));
    $this->post("{$base}/{$bsc->uuid}/pieces", ['kind' => 'commercial_invoice', 'file' => uploadOf('facture.png', pngBytes()), 'suite' => 'continuer'])->assertRedirect($step(4));
    expect($bsc->documents()->count())->toBe(2);

    $this->get($step(3))->assertOk()->assertSee('connaissement.pdf')->assertDontSee('portail.');
    $this->get($step(4))->assertOk()->assertSee('[à fournir]')->assertDontSee('portail.');
    $this->get($step(5))->assertOk()->assertSee("{$base}/{$bsc->uuid}/envoi\"", false)->assertDontSee('portail.');

    $this->post("{$base}/{$bsc->uuid}/envoi")->assertRedirect("{$base}/{$bsc->uuid}");
    expect($bsc->refresh()->status)->toBe(BscStatus::Submitted);
    $this->get("{$base}/{$bsc->uuid}")->assertOk()->assertSee('role="status"', false)->assertDontSee('/etape/')->assertDontSee('portail.');
})->with(['français' => BSC_URL, 'anglais' => BSC_URL_EN]);

test('un brouillon incomplet s’enregistre et se reprend à la première étape incomplète', function () {
    $this->post(BSC_URL.'/nouveau', ['organization' => $this->organization->uuid, 'vessel_name' => 'Aurore', 'suite' => 'brouillon'])
        ->assertRedirect(BSC_URL.'/'.($bsc = BscRequest::sole())->uuid.'/etape/1')->assertSessionHas('success');
    $this->get(BSC_URL."/{$bsc->uuid}/etape/1")->assertSee('value="Aurore"', false)->assertSee("Brouillon enregistré à 10\u{00A0}h\u{00A0}42");
    $this->get(BSC_URL)->assertSee('Reprendre')->assertSee("/{$bsc->uuid}/etape/1\"", false);

    $this->put(BSC_URL."/{$bsc->uuid}/etape/1", [...($this->form)(1), 'suite' => 'brouillon'])->assertRedirect(BSC_URL."/{$bsc->uuid}/etape/1");
    $this->get(BSC_URL)->assertSee("/{$bsc->uuid}/etape/2\"", false);
    $this->put(BSC_URL."/{$bsc->uuid}/etape/2", [...($this->form)(2), 'suite' => 'precedente'])->assertRedirect(BSC_URL."/{$bsc->uuid}/etape/1");
    $this->travel(1)->days();
    $this->get(BSC_URL."/{$bsc->uuid}/etape/2")->assertSee('value="38 400,5"', false)->assertSee("MSCU 482193-0\r\nMSCU 482207-4", false)
        ->assertSee('Brouillon enregistré le 19 déc. 2026');
    $this->get(BSC_URL)->assertSee("/{$bsc->uuid}/etape/3\"", false);
});

test('le même formulaire envoyé deux fois ne crée qu’un brouillon, mis à jour', function () {
    $data = [...($this->new)(), 'cle' => (string) Str::uuid(), 'suite' => 'continuer'];

    $this->post(BSC_URL.'/nouveau', $data);
    $this->post(BSC_URL.'/nouveau', [...$data, 'vessel_name' => 'Boréal'])->assertRedirect(BSC_URL.'/'.BscRequest::sole()->uuid.'/etape/2');

    expect(BscRequest::sole()->vessel_name)->toBe('Boréal');
});

test('une saisie refusée n’enregistre rien, garde le texte et relie l’erreur au champ', function () {
    $bsc = ($this->draft)();
    $url = BSC_URL."/{$bsc->uuid}/etape/2";

    $this->from($url)->put($url, ($this->form)(2, ['goods_description' => 'Nouveau texte', 'hs_code' => '87', 'container_numbers' => "MSCU 482193-0\nFAUX-1\nFAUX-2"]))->assertRedirect($url);
    expect($bsc->refresh()->goods_description)->not->toBe('Nouveau texte');

    $html = $this->get($url)->assertSee('value="Nouveau texte"', false)->assertSee("«\u{00A0}FAUX-1\u{00A0}»")->assertSee("«\u{00A0}FAUX-2\u{00A0}»")->getContent();
    expect($html)->toMatch('~<input[^>]*value="87"[^>]*aria-invalid="true"[^>]*aria-describedby="f-hs-code-erreur"~s')
        ->toMatch('~<textarea[^>]*aria-invalid="true"[^>]*aria-describedby="f-container-numbers-aide f-container-numbers-erreur"~s');

    $url = BSC_URL."/{$bsc->uuid}/etape/1";
    $this->put($url, ['port_of_loading' => 'Anvers', 'port_of_discharge' => 'CIABJ'])->assertSessionHasErrors(['port_of_loading' => __('portail.bsc.errors.port')]);
    $this->put($url, ['port_of_loading' => 'ciabj', 'port_of_discharge' => 'CIABJ'])->assertSessionHasErrors(['port_of_discharge' => __('portail.bsc.errors.same_port')]);
});

test('une pièce refusée est expliquée, avec la limite réelle de taille', function (Closure $file, string $error) {
    $bsc = ($this->draft)();
    $url = BSC_URL."/{$bsc->uuid}/etape/3";

    $this->from($url)->post(BSC_URL."/{$bsc->uuid}/pieces", ['kind' => 'other', 'file' => $file(), 'suite' => 'continuer'])->assertRedirect($url);
    $this->get($url)->assertOk()->assertSee('id="f-file-erreur">'.__($error, ['limit' => UploadLimit::label()]), false);
    expect($bsc->documents()->count())->toBe(0);
})->with([
    'faux PDF' => [fn () => uploadOf('faux.pdf', 'texte'), 'domain.file_type'],
    'refusé par PHP' => [fn () => new UploadedFile(tempnam(sys_get_temp_dir(), 'bsc'), 'lourd.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true), 'portail.bsc.errors.file_too_large'],
    'plus que le domaine' => [fn () => UploadedFile::fake()->create('lourd.pdf', 10241, 'application/pdf'), 'portail.bsc.errors.file_too_large'],
]);

test('sans fichier, « Joindre » le demande et « Continuer » passe à la suite', function () {
    $bsc = ($this->draft)();

    $this->post(BSC_URL."/{$bsc->uuid}/pieces", ['kind' => 'other', 'suite' => 'joindre'])->assertSessionHasErrors(['file' => __('portail.bsc.errors.file_required')]);
    $this->post(BSC_URL."/{$bsc->uuid}/pieces", ['kind' => 'other', 'suite' => 'continuer'])->assertRedirect(BSC_URL."/{$bsc->uuid}/etape/4")->assertSessionHasNoErrors();
});

test('un envoi plus lourd que la limite de PHP ramène au formulaire, dans la bonne langue', function (string $base, string $text) {
    $bsc = ($this->draft)();
    $url = "{$base}/{$bsc->uuid}/etape/3?fichier=trop-lourd";

    $this->call('POST', "{$base}/{$bsc->uuid}/pieces", server: ['CONTENT_LENGTH' => 900 * 1024 * 1024])->assertRedirect($url);
    $this->get($url)->assertOk()->assertSee($text)->assertSee('aria-invalid="true"', false);
    $this->call('POST', 'http://localhost/connexion', server: ['CONTENT_LENGTH' => 900 * 1024 * 1024])->assertStatus(413);
})->with([[BSC_URL, 'Ce fichier est trop lourd'], [BSC_URL_EN, 'This file is too large']]);

test('une pièce se retire, sauf si l’OIC l’a acceptée', function () {
    $bsc = ($this->at)(BscStatus::Incomplete, ['complement_reason' => 'Facture <illisible>']);
    [$accepted, $rejected] = $bsc->documents;
    $accepted->forceFill(['status' => ReviewStatus::Accepted])->save();
    $rejected->forceFill(['status' => ReviewStatus::Rejected, 'comment' => 'Montant absent'])->save();
    $url = BSC_URL."/{$bsc->uuid}/pieces/";

    $html = $this->get(BSC_URL."/{$bsc->uuid}/etape/3")->assertSee('Facture <illisible>')->assertSee('Montant absent')->getContent();
    expect(substr_count($html, 'value="delete"'))->toBe(1);

    $this->delete($url.$rejected->uuid)->assertRedirect(BSC_URL."/{$bsc->uuid}/etape/3")->assertSessionHas('success');
    $this->delete($url.$accepted->uuid)->assertSessionHas('error', __('domain.bsc_document_locked'));
    expect($bsc->documents()->pluck('id')->all())->toBe([$accepted->id]);
});

test('un dossier d’une autre structure est introuvable, dans les pages et dans les actions', function () {
    $other = bscAt(BscStatus::Draft, Organization::factory()->verified()->create());
    $mine = ($this->at)(BscStatus::Draft);
    $document = $other->documents->first();

    foreach (['', '/etape/1', '/pdf', "/pieces/{$document->uuid}"] as $path) {
        $this->get(BSC_URL."/{$other->uuid}{$path}")->assertNotFound();
    }
    foreach (['envoi', 'annulation', 'paiement', 'pieces', 'nouvelle-demande'] as $path) {
        $this->post(BSC_URL."/{$other->uuid}/{$path}")->assertNotFound();
    }
    $this->put(BSC_URL."/{$other->uuid}/etape/1", ['vessel_name' => 'Pirate'])->assertNotFound();
    // Pièce d'un autre dossier sous l'adresse du sien
    $this->get(URL::temporarySignedRoute('app.bsc.documents.show', now()->addMinute(), ['bsc' => $mine, 'document' => $document]))->assertNotFound();
    $this->delete(BSC_URL."/{$mine->uuid}/pieces/{$document->uuid}")->assertNotFound();

    $this->get(BSC_URL)->assertSee($mine->reference)->assertDontSee($other->reference);
    expect($other->refresh())->status->toBe(BscStatus::Draft)->vessel_name->toBe('Navire de test');
});

test('un membre simple prépare un dossier, sans pouvoir l’envoyer ni le payer, et sait pourquoi', function () {
    $draft = ($this->at)(BscStatus::Draft);
    $due = ($this->at)(BscStatus::AwaitingPayment, ['fee_decision' => BscFeeDecision::Charged, 'amount_xof' => 25000]);
    ($this->as)(OrganizationRole::Agent);

    $this->get(BSC_URL."/{$draft->uuid}/etape/5")->assertSee('reviennent au titulaire')->assertDontSee('/envoi"', false);
    $this->get(BSC_URL."/{$due->uuid}")->assertSee('reviennent au titulaire')->assertDontSee('/paiement"', false);
    $this->put(BSC_URL."/{$draft->uuid}/etape/1", ['vessel_name' => 'Aurore'])->assertSessionHasNoErrors();
    $this->post(BSC_URL."/{$draft->uuid}/envoi")->assertForbidden();
    $this->post(BSC_URL."/{$due->uuid}/paiement", ['cle' => (string) Str::uuid()])->assertForbidden();
    expect($draft->refresh())->vessel_name->toBe('Aurore')->status->toBe(BscStatus::Draft);

    ($this->as)(OrganizationRole::Manager);
    $this->get(BSC_URL."/{$draft->uuid}/etape/5")->assertSee('/envoi"', false)->assertDontSee('reviennent au titulaire');
});

test('une structure non vérifiée prépare sans envoyer ; suspendue, elle consulte seulement', function () {
    $bsc = ($this->at)(BscStatus::Draft);
    $status = function (VerificationStatus $status) {
        $this->organization->forceFill(['verification_status' => $status])->save();
        $this->actingAs($this->user->fresh());
    };

    $status(VerificationStatus::Pending);
    $this->get(BSC_URL."/{$bsc->uuid}/etape/5")->assertOk()->assertSee('aura vérifié votre structure')->assertDontSee('/envoi"', false);

    $status(VerificationStatus::Suspended);
    $this->get(BSC_URL)->assertOk()->assertSee('est suspendue par l’OIC')->assertDontSee('/nouveau"', false)->assertDontSee('Reprendre');
    $this->get(BSC_URL.'/nouveau')->assertRedirect(BSC_URL);
    $this->get(BSC_URL."/{$bsc->uuid}/etape/1")->assertRedirect(BSC_URL."/{$bsc->uuid}");
    $this->get(BSC_URL."/{$bsc->uuid}")->assertOk()->assertSee('ne peut être ni modifié')->assertDontSee('/etape/')->assertDontSee('/annulation"', false);
    $this->post(BSC_URL.'/nouveau', ($this->new)())->assertForbidden();
});

test('la fiche explique chaque statut et n’offre que les actions possibles', function (BscStatus $status, array $data, array $seen, array $unseen) {
    $bsc = ($this->at)($status, $data);

    $response = $this->get(BSC_URL."/{$bsc->uuid}")->assertOk()->assertSee($bsc->reference)->assertSee($status->label())->assertSee('Anvers (BEANR)')->assertDontSee('portail.');
    foreach ($seen as $text) {
        $response->assertSee($text, false);
    }
    foreach ($unseen as $text) {
        $response->assertDontSee($text, false);
    }
    $this->get(BSC_URL_EN."/{$bsc->uuid}")->assertOk()->assertSee('Antwerp (BEANR)')->assertDontSee('portail.');
})->with([
    'brouillon' => [BscStatus::Draft, [], ['Reprendre la demande', '/annulation"', 'Fixé par l’OIC'], ['FCFA', '/paiement"']],
    'soumis' => [BscStatus::Submitted, [], ['va la prendre en charge', 'Fixé par l’OIC'], ['/etape/', '/annulation"', 'FCFA']],
    'en traitement' => [BscStatus::InReview, [], ['contrôle votre dossier'], ['/etape/', '/annulation"']],
    'à compléter' => [BscStatus::Incomplete, ['complement_reason' => 'Page 2 absente'], ['Page 2 absente', 'Compléter le dossier', '/etape/3"', '/annulation"'], ['/paiement"']],
    'à payer' => [BscStatus::AwaitingPayment, ['fee_decision' => 'charged', 'amount_xof' => 25000], ["25\u{00A0}000\u{00A0}FCFA", '/paiement"'], ['/etape/', 'Sans frais']],
    'validé sans frais, PDF en préparation' => [BscStatus::Validated, ['fee_decision' => 'waived'], ['Sans frais', 'en cours de préparation'], ['FCFA', '/pdf?', '/paiement"']],
    'validé avant la décision de frais' => [BscStatus::Validated, [], ['Aucune décision de frais enregistrée'], ['Sans frais']],
    'refusé' => [BscStatus::Rejected, ['rejection_reason' => 'Doublon du dossier'], ['Doublon du dossier', '/nouvelle-demande"', 'Refaire une demande', 'Contacter l’OIC'], ['/etape/', '/annulation"']],
    'annulé' => [BscStatus::Cancelled, [], ['est annulée'], ['/etape/', '/annulation"', '/nouvelle-demande"']],
]);

test('l’historique donne l’origine et le motif, jamais le nom d’un agent', function () {
    $agent = User::factory()->staff(StaffRole::BscOfficer)->create(['name' => 'Agent Secret']);
    $bsc = ($this->at)(BscStatus::Draft);
    $bsc->transitionTo(BscStatus::Submitted, $this->user);
    $bsc->transitionTo(BscStatus::InReview, $agent);
    $bsc->transitionTo(BscStatus::Incomplete, $agent, 'Facture absente');

    $this->get(BSC_URL."/{$bsc->uuid}")->assertSeeInOrder(['Historique', 'À compléter', 'OIC', 'Facture absente', 'En traitement', 'Soumis', 'Votre structure', 'Demande créée'])
        ->assertDontSee('Agent Secret');
});

test('un échec de transmission au GUCE se lit « en cours » chez le chargeur', function () {
    $bsc = ($this->at)(BscStatus::Validated, ['guce_status' => GuceStatus::Failed]);

    $this->get(BSC_URL."/{$bsc->uuid}")->assertSee('Transmission en cours')->assertDontSee('Transmission en échec');
    $this->get(BSC_URL_EN."/{$bsc->uuid}")->assertSee(__('enums.guce_status.pending', locale: 'en'))->assertDontSee(__('enums.guce_status.failed', locale: 'en'));
});

test('un BSC refusé se refait : nouveau brouillon à l’étape 1, informations reprises et message', function (string $base, string $message) {
    $bsc = ($this->at)(BscStatus::Rejected, ['rejection_reason' => 'Doublon', 'eta' => '2026-12-18']);
    ($this->as)(OrganizationRole::Agent);
    preg_match('~/nouvelle-demande".*?name="cle" value="([^"]+)"~s', $this->get("{$base}/{$bsc->uuid}")->assertOk()->getContent(), $found);

    $response = $this->post("{$base}/{$bsc->uuid}/nouvelle-demande", ['cle' => $found[1]]);

    $draft = BscRequest::query()->whereKeyNot($bsc->id)->sole();
    $response->assertRedirect("{$base}/{$draft->uuid}/etape/1");
    $this->get("{$base}/{$draft->uuid}/etape/1")->assertOk()->assertSee($message)->assertSee($bsc->reference)->assertSee('value="Navire de test"', false)
        ->assertSee('name="eta"', false)->assertDontSee('2026-12-18')->assertDontSee('portail.');
    expect($draft->status)->toBe(BscStatus::Draft)->and($draft->documents()->count())->toBe(0)->and($bsc->fresh()->status)->toBe(BscStatus::Rejected);
})->with([[BSC_URL, 'les pièces sont à joindre de nouveau'], [BSC_URL_EN, 'documents must be attached again']]);

test('le même formulaire « Refaire une demande » ramène à la copie, même si elle n’est plus modifiable', function () {
    $bsc = ($this->at)(BscStatus::Rejected);
    $again = fn () => $this->post(BSC_URL."/{$bsc->uuid}/nouvelle-demande", ['cle' => '0b6f3f0e-5a43-4d8e-9c1b-2f7d5a1c9e10']);

    $again();
    $draft = BscRequest::query()->whereKeyNot($bsc->id)->sole();
    $again()->assertRedirect(BSC_URL."/{$draft->uuid}/etape/1")->assertSessionHas('info')->assertSessionMissing('success');

    $draft->forceFill(['status' => BscStatus::Submitted])->save();
    $again()->assertRedirect(BSC_URL."/{$draft->uuid}");
    $this->get(BSC_URL."/{$draft->uuid}")->assertOk()->assertSee('ne peut plus être modifié')->assertSee($draft->reference);
    $this->assertDatabaseCount('bsc_requests', 2);
});

test('seul un BSC refusé se refait, avec une clé', function () {
    $submitted = ($this->at)(BscStatus::Submitted);
    $rejected = ($this->at)(BscStatus::Rejected);

    $this->post(BSC_URL."/{$submitted->uuid}/nouvelle-demande", ['cle' => (string) Str::uuid()])
        ->assertSessionHas('error', __('domain.bsc_not_rejected', ['status' => 'Soumis']));
    $this->post(BSC_URL."/{$rejected->uuid}/nouvelle-demande")->assertSessionHasErrors('cle');
    $this->assertDatabaseCount('bsc_requests', 2);
});

test('suspendue, une structure lit pourquoi elle ne peut pas refaire sa demande', function () {
    $bsc = ($this->at)(BscStatus::Rejected, ['rejection_reason' => 'Doublon']);
    $this->organization->forceFill(['verification_status' => VerificationStatus::Suspended])->save();
    $this->actingAs($this->user->fresh());

    $this->get(BSC_URL."/{$bsc->uuid}")->assertOk()->assertSee('Doublon')->assertSee('ne peut être ni modifié')->assertDontSee('/nouvelle-demande"', false)->assertDontSee('Refaire une demande');
    $this->post(BSC_URL."/{$bsc->uuid}/nouvelle-demande", ['cle' => (string) Str::uuid()])->assertForbidden();
    $this->assertDatabaseCount('bsc_requests', 1);
});

test('le lien de l’e-mail ouvre le dossier', function () {
    $bsc = ($this->at)(BscStatus::Incomplete, ['complement_reason' => 'Facture absente']);
    $url = (new BscStatusUpdated($bsc, BscStatus::Incomplete, 'Facture absente'))->toMail($this->user)->actionUrl;

    $this->get($url)->assertOk()->assertSee($bsc->reference);
});

test('un dossier envoyé ne se modifie plus : l’étape ramène au dossier avec le motif', function () {
    $bsc = ($this->at)(BscStatus::Submitted);

    $this->get(BSC_URL."/{$bsc->uuid}/etape/2")->assertRedirect(BSC_URL."/{$bsc->uuid}")->assertSessionHas('info', __('domain.bsc_not_editable', ['status' => 'Soumis']));
    $this->put(BSC_URL."/{$bsc->uuid}/etape/1", ['vessel_name' => 'Aurore'])->assertSessionHas('error');
    expect($bsc->refresh()->vessel_name)->toBe('Navire de test');
});

test('un envoi incomplet est refusé et les manques sont affichés', function () {
    $bsc = ($this->draft)();
    $url = BSC_URL."/{$bsc->uuid}/etape/5";

    $this->from($url)->post(BSC_URL."/{$bsc->uuid}/envoi")->assertRedirect($url);
    $this->get($url)->assertOk()->assertSee('role="alert"', false)->assertSee(__('domain.bsc_document_missing', ['document' => 'Facture commerciale']));
    expect($bsc->refresh()->status)->toBe(BscStatus::Draft);
});

test('un brouillon s’annule', function () {
    $bsc = ($this->draft)();

    $this->post(BSC_URL."/{$bsc->uuid}/annulation")->assertRedirect(BSC_URL."/{$bsc->uuid}")->assertSessionHas('success');
    expect($bsc->refresh()->status)->toBe(BscStatus::Cancelled);
});

test('le paiement simulé est expliqué sans quitter le portail, puis le reçu et le BSC se téléchargent', function () {
    $bsc = ($this->at)(BscStatus::AwaitingPayment, ['fee_decision' => BscFeeDecision::Charged, 'amount_xof' => 25000], ReviewStatus::Accepted);
    $page = BSC_URL."/{$bsc->uuid}";

    $this->post($page.'/paiement', ['cle' => (string) Str::uuid()])->assertRedirect($page.'#paiement');
    $payment = Payment::sole();
    expect($payment)->amount_xof->toBe(25000)->status->toBe(PaymentStatus::Pending);
    $this->get($page)->assertSee('Paiement simulé')->assertDontSee('simulate-payment')->assertDontSee('.invalid');
    $this->app->detectEnvironment(fn () => 'local');
    $this->get($page)->assertSee('php artisan portail:simulate-payment '.$payment->uuid);
    $this->app->detectEnvironment(fn () => 'testing');

    $this->artisan('portail:simulate-payment', ['payment' => $payment->uuid])->assertSuccessful();
    $this->get($page)->assertSee('Votre BSC est validé')->assertDontSee('Paiement simulé');
    $this->get(($this->link)($page, $page.'/pdf'))->assertOk()->assertDownload($bsc->reference.'.pdf');
    $this->get(($this->link)($page, $page.'/paiements/'))->assertOk()->assertDownload('recu-'.$bsc->reference.'.pdf');
    $this->get(BSC_URL)->assertSee('Télécharger')->assertSee($page.'/pdf?', false);
});

test('après un échec, un nouveau paiement est proposé', function () {
    $bsc = ($this->at)(BscStatus::AwaitingPayment, ['fee_decision' => BscFeeDecision::Charged, 'amount_xof' => 25000]);
    Payment::factory()->for($this->organization)->create(['payable_id' => $bsc->id, 'amount_xof' => 25000, 'status' => PaymentStatus::Failed]);

    $this->get(BSC_URL."/{$bsc->uuid}")->assertSee('n’a pas abouti')->assertSee('/paiement"', false);
});

test('un téléchargement demande une adresse signée, encore valable, et un membre de la structure', function (string $base) {
    $bsc = ($this->at)(BscStatus::Submitted);
    $page = "{$base}/{$bsc->uuid}";
    $url = ($this->link)($page, $page.'/pieces/');

    $this->get($url)->assertOk()->assertDownload('bill_of_lading.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(Str::before($url, '?'))->assertRedirect($page)->assertSessionHas('error');
    $this->actingAs(User::factory()->inOrganization(Organization::factory()->verified()->create())->create())->get($url)->assertNotFound();
    $this->travel(16)->minutes();
    $this->actingAs($this->user)->get($url)->assertRedirect($page)->assertSessionHas('error');
    auth()->logout();
    $this->get($url)->assertRedirect(route('login'));
})->with(['français' => BSC_URL, 'anglais' => BSC_URL_EN]);

test('la liste se filtre par statut et se cherche, avec un état vide', function () {
    $this->get(BSC_URL)->assertOk()->assertSee('Aucun BSC pour le moment')->assertSee('/nouveau"', false)->assertDontSee('BSC-2026-');

    foreach ([['BSC-2026-70001', BscStatus::Draft, 'Riz'], ['BSC-2026-70002', BscStatus::Incomplete, 'Écrous'], ['BSC-2026-70003', BscStatus::Validated, 'Lot_A 100% coton'], ['BSC-2026-70004', BscStatus::Rejected, 'Sel']] as [$reference, $status, $goods]) {
        ($this->draft)(['reference' => $reference, 'status' => $status, 'goods_description' => $goods, 'vessel_name' => 'Navire'])->save();
    }
    $found = function (string $query) {
        preg_match_all('~<td class="ref"><a [^>]+>BSC-2026-7000(\d)<~', $this->get(BSC_URL.'?'.$query)->assertOk()->getContent(), $rows);

        return implode('', $rows[1]);
    };

    expect($found(''))->toBe('4321')->and($found('statut=en-traitement'))->toBe('2')->and($found('statut=a-completer'))->toBe('2')
        ->and($found('statut=valides'))->toBe('3')->and($found('statut=brouillons'))->toBe('1')->and($found('statut=clos'))->toBe('4')->and($found('statut=a-payer'))->toBe('')
        ->and($found('recherche=70003'))->toBe('3')->and($found('recherche='.urlencode('écrous')))->toBe('2')->and($found('recherche='.urlencode('lot_a 100%')))->toBe('3')
        ->and($found('recherche=anvers&statut=clos'))->toBe('4')->and($found('recherche=introuvable'))->toBe('')->and($found('recherche[]=x'))->toBe('4321');
    $this->get(BSC_URL.'?recherche='.urlencode('"><script>x'))->assertSee('Aucun BSC ne correspond')->assertDontSee('<script>x', false);
    $this->get(BSC_URL.'?statut=autre')->assertNotFound();
});

test('la liste est paginée et garde le filtre', function () {
    BscRequest::factory()->count(16)->for($this->organization)->create();

    $this->get(BSC_URL.'?statut=brouillons')->assertSee('1 à 15 sur 16')->assertSee('statut=brouillons&amp;page=2', false);
    $this->get(BSC_URL.'?statut=brouillons&page=2')->assertSee('16 à 16 sur 16');
    $this->get(BSC_URL.'?statut=brouillons&page=9')->assertRedirect(BSC_URL.'?statut=brouillons&page=2');
});

test('la fiche et l’étape d’un dossier vide ne supposent aucune donnée', function () {
    $bsc = new BscRequest;
    $bsc->organization()->associate($this->organization);
    $bsc->save();

    $this->get(BSC_URL)->assertSee('Trajet non renseigné');
    $this->get(BSC_URL."/{$bsc->uuid}")->assertOk()->assertSee('À compléter');
    foreach (range(1, 5) as $step) {
        $this->get(BSC_URL."/{$bsc->uuid}/etape/{$step}")->assertOk();
    }
});
