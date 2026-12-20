<?php

use App\Actions\Dut\CancelDutOnRequest;
use App\Enums\BscStatus;
use App\Enums\DutStatus;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Models\BscRequest;
use App\Models\Convoy;
use App\Models\DutDocument;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Dut\DutStatusUpdated;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const DUT_URL = 'http://localhost/espace/dut';
const DUT_URL_EN = 'http://localhost/en/espace/dut';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-19 10:42:00');
    Storage::fake('private');
    $this->seed(CatalogSeeder::class);
    $this->organization = Organization::factory()->verified()->create();
    $this->user = User::factory()->inOrganization($this->organization)->create();
    $this->actingAs($this->user);

    $this->at = fn (DutStatus $status, array $data = []) => dutAt($status, $this->organization, $data);
    $this->as = fn (OrganizationRole $role) => $this->actingAs(User::factory()->inOrganization($this->organization, $role)->create());
    /** Saisie telle que l'envoie le formulaire. */
    $this->form = fn (array $data = []) => [...dutInput(['tractor_plate' => ' 1234 ab  01 ', 'weight_kg' => "28\u{00A0}000,5", 'departure_time' => '', 'bsc_uuid' => '']), ...$data];
    $this->new = fn (array $data = []) => ($this->form)(['organization' => $this->organization->uuid, ...$data]);
});

test('parcours complet : brouillon, récapitulatif, émission, PDF, départ et arrivée', function (string $base) {
    $bsc = bscAt(BscStatus::InReview, $this->organization);
    $this->get($base.'/nouveau')->assertOk()->assertSee($bsc->reference)->assertDontSee('portail.');
    $this->assertDatabaseCount('dut_documents', 0);

    $this->post($base.'/nouveau', [...($this->new)(['bsc_uuid' => $bsc->uuid]), 'cle' => (string) Str::uuid(), 'suite' => 'verifier'])
        ->assertRedirect($base.'/'.($dut = DutDocument::sole())->uuid.'/verification');
    expect($dut)->status->toBe(DutStatus::Draft)->tractor_plate->toBe('1234 AB 01')->weight_kg->toBe('28000.50')
        ->organization_id->toBe($this->organization->id)->created_by->toBe($this->user->id)->bsc_request_id->toBe($bsc->id);

    $page = "{$base}/{$dut->uuid}";
    $this->get($page.'/verification')->assertOk()->assertSee('1234 AB 01')->assertSee('Ciment en sacs')->assertSee($bsc->reference)
        ->assertSee($page.'/emission"', false)->assertSee(__('portail.dut.review.final_title', locale: str_contains($base, '/en/') ? 'en' : 'fr'))->assertDontSee('portail.');

    $this->post($page.'/emission')->assertRedirect($page);
    expect($dut->refresh()->status)->toBe(DutStatus::Issued);
    $html = $this->get($page)->assertOk()->assertSee('data:image/svg+xml;base64,', false)->assertSee($page.'/depart"', false)
        ->assertSee($page.'/annulation"', false)->assertDontSee('/modification')->assertDontSee('portail.')->getContent();
    preg_match('~href="('.preg_quote($page, '~').'/pdf[^"]*)"~', $html, $pdf);
    $this->get(html_entity_decode($pdf[1]))->assertOk()->assertDownload($dut->reference.'.pdf');

    $this->post($page.'/depart')->assertRedirect($page);
    $this->get($page)->assertOk()->assertSee($page.'/arrivee"', false)->assertDontSee('/annulation"', false)->assertDontSee('/depart"', false);
    $this->post($page.'/arrivee')->assertRedirect($page);
    expect($dut->refresh())->status->toBe(DutStatus::Delivered)->arrived_at->not->toBeNull();
    $this->get($page)->assertOk()->assertSee('/pdf?', false)->assertDontSee('/arrivee"', false)->assertDontSee('portail.');
})->with(['français' => DUT_URL, 'anglais' => DUT_URL_EN]);

test('un brouillon incomplet s’enregistre ; le récapitulatif dit ce qui manque et ne propose pas d’émettre', function () {
    $this->post(DUT_URL.'/nouveau', ['organization' => $this->organization->uuid, 'origin' => 'Abidjan', 'suite' => 'brouillon'])
        ->assertRedirect(DUT_URL.'/'.($dut = DutDocument::sole())->uuid.'/modification')->assertSessionHas('success');
    $page = DUT_URL."/{$dut->uuid}";

    $this->get($page.'/modification')->assertSee('value="Abidjan"', false)->assertSee("Brouillon enregistré à 10\u{00A0}h\u{00A0}42");
    $this->get(DUT_URL)->assertSee('Reprendre')->assertSee($page.'/modification"', false);
    $this->get($page.'/verification')->assertOk()->assertSee('Il manque des informations')->assertSee('<li>Chauffeur</li>', false)->assertDontSee('/emission"', false);
    $this->get($page)->assertOk()->assertSee('À compléter');

    $this->from($page.'/verification')->post($page.'/emission')->assertRedirect($page.'/verification')->assertSessionHasErrors('driver_name');
    expect($dut->refresh()->status)->toBe(DutStatus::Draft);

    $this->put($page.'/modification', [...($this->form)(), 'suite' => 'verifier'])->assertRedirect($page.'/verification');
    $this->get(DUT_URL)->assertSee($page.'/verification"', false);
});

test('la date et l’heure de départ se saisissent, se réaffichent et ne se perdent pas', function () {
    $dut = ($this->at)(DutStatus::Draft);
    $url = DUT_URL."/{$dut->uuid}/modification";

    $this->put($url, ($this->form)(['departure_at' => '2026-12-24', 'departure_time' => '06:30']))->assertSessionHasNoErrors();
    expect($dut->refresh()->departure_at->toDateTimeString())->toBe('2026-12-24 06:30:00');
    $this->get($url)->assertSee('value="2026-12-24"', false)->assertSee('value="06:30"', false);
    $this->get(DUT_URL."/{$dut->uuid}")->assertSee("24 déc. 2026 à 6\u{00A0}h\u{00A0}30");

    $this->put($url, ($this->form)(['departure_at' => '2026-12-24']));
    $this->get($url)->assertDontSee('value="00:00"', false);
    $this->get(DUT_URL."/{$dut->uuid}")->assertSee('<dd>24 déc. 2026</dd>', false);

    $this->put($url, ($this->form)(['departure_at' => '', 'departure_time' => '06:30']))->assertSessionHasErrors('departure_at');
});

test('une saisie refusée n’enregistre rien, garde le texte et relie l’erreur au champ', function () {
    $dut = ($this->at)(DutStatus::Draft);
    $url = DUT_URL."/{$dut->uuid}/modification";

    $this->from($url)->put($url, ($this->form)(['origin' => 'Man', 'tractor_plate' => 'été#1', 'weight_kg' => 'lourd', 'driver_phone' => 'abc']))->assertRedirect($url);
    $this->get($url)->assertSee('value="Man"', false)->assertSee('value="été#1"', false)->assertSee(__('portail.dut.errors.plate'))
        ->assertSee(__('portail.dut.errors.weight'))->assertSee(__('portail.dut.errors.phone'))->assertSee('aria-describedby="f-tractor-plate-erreur"', false);
    $this->put($url, ($this->form)(['trailer_plate' => '1234 AB 01']))->assertSessionHasErrors(['trailer_plate' => __('portail.dut.errors.same_plate')]);
    expect($dut->refresh()->origin)->toBe('Abidjan');
});

test('double envoi : un seul brouillon, et une seule émission', function () {
    $form = [...($this->new)(), 'cle' => (string) Str::uuid(), 'suite' => 'verifier'];
    $this->post(DUT_URL.'/nouveau', $form);
    $this->post(DUT_URL.'/nouveau', [...$form, 'origin' => 'San Pedro'])->assertSessionHasNoErrors();
    $dut = DutDocument::sole();
    expect($dut->origin)->toBe('San Pedro');

    $page = DUT_URL."/{$dut->uuid}";
    $this->post($page.'/emission');
    $token = $dut->refresh()->qr_token;
    $this->from($page.'/verification')->followingRedirects()->post($page.'/emission')->assertOk()->assertSee('Votre DUT est émis');
    expect($dut->refresh())->qr_token->toBe($token)->and($dut->statusHistories()->count())->toBe(1);

    // Le formulaire d'origine, renvoyé après l'émission, ne change plus rien.
    $this->post(DUT_URL.'/nouveau', [...$form, 'origin' => 'Man'])->assertSessionHas('error');
    $this->assertDatabaseCount('dut_documents', 1);
    expect($dut->refresh()->origin)->toBe('San Pedro');
});

test('un DUT émis ne se modifie plus : la page le dit', function () {
    $dut = ($this->at)(DutStatus::Issued);
    $page = DUT_URL."/{$dut->uuid}";

    foreach (['/modification', '/verification'] as $path) {
        $this->get($page.$path)->assertRedirect($page)->assertSessionHas('info', __('domain.dut_not_editable', ['status' => 'Émis']));
    }
    $this->put($page.'/modification', ($this->form)(['origin' => 'Man']))->assertSessionHas('error');
    expect($dut->refresh()->origin)->toBe('Abidjan');
});

test('un DUT d’une autre structure est introuvable, dans les pages et dans les actions', function () {
    $other = dutAt(DutStatus::Issued, Organization::factory()->verified()->create());
    $page = DUT_URL."/{$other->uuid}";

    foreach (['', '/modification', '/verification', '/pdf'] as $path) {
        $this->get($page.$path)->assertNotFound();
    }
    foreach (['emission', 'depart', 'arrivee', 'annulation'] as $path) {
        $this->post("{$page}/{$path}")->assertNotFound();
    }
    $this->put($page.'/modification', ['origin' => 'Pirate'])->assertNotFound();
    $this->get(DUT_URL)->assertDontSee($other->reference);
    expect($other->refresh())->status->toBe(DutStatus::Issued)->origin->toBe('Abidjan');
});

test('un membre simple prépare et annule un brouillon, sans pouvoir émettre ni suivre, et sait pourquoi', function () {
    $draft = ($this->at)(DutStatus::Draft);
    $issued = ($this->at)(DutStatus::Issued);
    ($this->as)(OrganizationRole::Agent);

    $this->get(DUT_URL."/{$draft->uuid}/modification")->assertSee('Vérifier le DUT')->assertDontSee('Émettre le DUT');
    $this->get(DUT_URL."/{$draft->uuid}/verification")->assertSee(__('portail.dut.blocked.role'))->assertDontSee('/emission"', false);
    $this->get(DUT_URL."/{$draft->uuid}")->assertSee('/annulation"', false);
    $this->get(DUT_URL."/{$issued->uuid}")->assertSee(__('portail.dut.blocked.track'))->assertDontSee('/depart"', false)->assertDontSee('/annulation"', false);
    $this->post(DUT_URL."/{$draft->uuid}/emission")->assertForbidden();
    $this->post(DUT_URL."/{$issued->uuid}/depart")->assertForbidden();
    $this->post(DUT_URL."/{$issued->uuid}/annulation")->assertForbidden();
    expect($issued->refresh()->status)->toBe(DutStatus::Issued);

    ($this->as)(OrganizationRole::Manager);
    $this->get(DUT_URL."/{$draft->uuid}/verification")->assertSee('/emission"', false)->assertDontSee(__('portail.dut.blocked.role'));
    $this->post(DUT_URL."/{$issued->uuid}/depart")->assertSessionHas('success');
});

test('une structure non vérifiée prépare sans émettre, mais un camion parti peut arriver ; suspendue, elle consulte', function () {
    $draft = ($this->at)(DutStatus::Draft);
    $moving = ($this->at)(DutStatus::InTransit);
    $status = function (VerificationStatus $status) {
        $this->organization->forceFill(['verification_status' => $status])->save();
        $this->actingAs($this->user->fresh());
    };

    $status(VerificationStatus::Pending);
    $this->get(DUT_URL."/{$draft->uuid}/verification")->assertSee(__('portail.dut.blocked.pending'))->assertDontSee('/emission"', false);
    $this->get(DUT_URL."/{$moving->uuid}")->assertSee('/arrivee"', false)->assertDontSee(__('portail.dut.blocked.pending'));

    $status(VerificationStatus::Suspended);
    $this->get(DUT_URL)->assertOk()->assertSee('est suspendue par l’OIC')->assertDontSee('/nouveau"', false);
    $this->get(DUT_URL.'/nouveau')->assertRedirect(DUT_URL);
    $this->get(DUT_URL."/{$draft->uuid}/verification")->assertRedirect(DUT_URL."/{$draft->uuid}");
    $this->get(DUT_URL."/{$draft->uuid}")->assertSee(__('portail.dut.blocked.suspended'))->assertDontSee('/annulation"', false);
    $this->get(DUT_URL."/{$moving->uuid}")->assertSee(__('portail.dut.blocked.suspended'))->assertDontSee('/arrivee"', false);
    $this->post(DUT_URL.'/nouveau', ($this->new)())->assertForbidden();
});

test('annulé par l’OIC : le motif est lu, sans le nom de l’agent, ni PDF ni QR code', function () {
    $agent = User::factory()->staff(StaffRole::DutOfficer)->create(['name' => 'Agent Secret']);
    $dut = ($this->at)(DutStatus::Issued);
    app(CancelDutOnRequest::class)->handle($dut, $agent, 'Camion <en panne>');

    $this->get(DUT_URL."/{$dut->uuid}")->assertOk()->assertSee('Camion <en panne>')->assertSee('éditez un nouveau DUT')
        ->assertDontSee('Agent Secret')->assertDontSee('data:image/svg+xml', false)->assertDontSee('/pdf?', false);
    $this->get((new DutStatusUpdated($dut, DutStatus::Cancelled, 'x'))->toMail($this->user)->actionUrl)->assertOk()->assertSee($dut->reference);
});

test('la fiche montre le BSC et le convoi, et annonce un PDF en préparation', function () {
    Queue::fake();
    $convoy = Convoy::factory()->for($this->organization)->create();
    $bsc = bscAt(BscStatus::Submitted, $this->organization);
    $dut = ($this->at)(DutStatus::Issued, ['convoy_id' => $convoy->id, 'bsc_request_id' => $bsc->id]);

    $this->get(DUT_URL."/{$dut->uuid}")->assertSee($convoy->reference)->assertSee("/espace/bsc/{$bsc->uuid}\"", false)
        ->assertSee('en cours de préparation')->assertDontSee('/pdf?', false);
    $this->get(DUT_URL."/{$dut->uuid}/pdf")->assertNotFound();
});

test('un BSC annulé depuis reste signalé jusqu’à ce qu’on le remplace', function () {
    $bsc = bscAt(BscStatus::Cancelled, $this->organization);
    $dut = ($this->at)(DutStatus::Draft, ['bsc_request_id' => $bsc->id]);
    $page = DUT_URL."/{$dut->uuid}";

    $this->get($page.'/verification')->assertSee(__('portail.dut.review.bsc', ['reference' => $bsc->reference]))->assertDontSee('/emission"', false);
    $this->get($page.'/modification')->assertSee($bsc->reference.', refusé ou annulé');
    $this->put($page.'/modification', ($this->form)(['bsc_uuid' => $bsc->uuid]))->assertSessionHasErrors('bsc_uuid');
    $this->put($page.'/modification', ($this->form)())->assertSessionHasNoErrors();
    $this->get($page.'/verification')->assertSee('/emission"', false);
});

test('le PDF demande une adresse signée, encore valable', function () {
    Storage::disk('private')->put('dut/essai.pdf', 'contenu');
    $dut = ($this->at)(DutStatus::Issued, ['pdf_path' => 'dut/essai.pdf']);
    $page = DUT_URL."/{$dut->uuid}";

    $this->get($page.'/pdf')->assertRedirect($page)->assertSessionHas('error');
    $url = URL::temporarySignedRoute('app.dut.pdf', now()->addMinutes(15), ['dut' => $dut]);
    $this->get($url)->assertDownload($dut->reference.'.pdf');
    $this->travel(16)->minutes();
    $this->get($url)->assertRedirect($page);
});

test('la liste se filtre, se cherche par immatriculation, se pagine et a un état vide', function () {
    $this->get(DUT_URL)->assertOk()->assertSee('Aucun DUT pour le moment')->assertDontSee('DUT-2026-11873');

    foreach ([1 => DutStatus::Draft, 2 => DutStatus::Issued, 3 => DutStatus::InTransit, 4 => DutStatus::Delivered, 5 => DutStatus::Cancelled] as $number => $status) {
        ($this->at)($status, ['reference' => "DUT-2026-7000{$number}", 'tractor_plate' => "90{$number} XY 01"]);
    }
    $found = function (string $query) {
        preg_match_all('~<td class="ref"><a [^>]+>DUT-2026-7000(\d)<~', $this->get(DUT_URL.'?'.$query)->assertOk()->getContent(), $rows);

        return implode('', $rows[1]);
    };
    expect($found(''))->toBe('54321')->and($found('statut=emis'))->toBe('2')->and($found('statut=en-transit'))->toBe('3')->and($found('statut=livres'))->toBe('4')
        ->and($found('statut=brouillons'))->toBe('1')->and($found('statut=annules'))->toBe('5')->and($found('recherche=903xy01'))->toBe('3')
        ->and($found('recherche=70002&statut=annules'))->toBe('')->and($found('recherche[]=x'))->toBe('54321');
    $this->get(DUT_URL.'?recherche='.urlencode('"><script>x'))->assertSee('Aucun DUT ne correspond')->assertDontSee('<script>x', false);
    $this->get(DUT_URL.'?statut=autre')->assertNotFound();

    DutDocument::factory()->count(11)->for($this->organization)->create();
    $this->get(DUT_URL.'?recherche=abidjan')->assertSee('1 à 15 sur 16')->assertSee('recherche=abidjan&amp;page=2', false);
    $this->get(DUT_URL.'?page=9')->assertRedirect(DUT_URL.'?page=2');
});

test('la structure affichée est contrôlée à la création', function () {
    $this->post(DUT_URL.'/nouveau', ($this->form)())->assertSessionHasErrors('organization');
    $this->post(DUT_URL.'/nouveau', ($this->new)(['organization' => (string) Str::uuid()]))->assertSessionHas('error');
    $this->assertDatabaseCount('dut_documents', 0);
});

test('« Passer à cette structure » garde la personne sur le dossier', function (string $space, string $type) {
    $second = Organization::factory()->verified()->create(['legal_name' => 'Seconde SA']);
    $this->actingAs($user = User::factory()->inOrganization($this->organization)->inOrganization($second)->create());
    $file = $type === 'dut' ? dutAt(DutStatus::Draft, $second) : BscRequest::factory()->for($second)->create();
    $page = "{$space}/{$type}/{$file->uuid}";
    $activate = "{$space}/structure/{$second->uuid}/activation";

    $this->get($page)->assertOk()->assertSee($activate)->assertSee('<input type="hidden" name="'.$type.'" value="'.$file->uuid.'">', false);
    $this->post($activate, [$type => $file->uuid])->assertRedirect($page)->assertSessionHas('success');
    expect($user->fresh()->currentOrganization()->is($second))->toBeTrue();
    $this->get($page)->assertOk()->assertDontSee($activate);
})->with(['http://localhost/espace', 'http://localhost/en/espace'])->with(['bsc', 'dut']);

test('au changement de structure, seul un dossier de la structure choisie est ouvert, jamais une adresse reçue', function (array $data) {
    $second = Organization::factory()->verified()->create();
    $this->actingAs(User::factory()->inOrganization($this->organization)->inOrganization($second)->create());

    $this->from('https://exemple.test/piege')->post("http://localhost/espace/structure/{$second->uuid}/activation", $data)
        ->assertRedirect('http://localhost/espace');
})->with([
    'dossier de l’ancienne structure' => fn () => ['dut' => ($this->at)(DutStatus::Draft)->uuid],
    'dossier d’un tiers' => fn () => ['dut' => dutAt(DutStatus::Draft, Organization::factory()->create())->uuid],
    'adresses' => fn () => ['dut' => 'https://exemple.test', 'bsc' => ['//exemple.test'], 'retour' => 'https://exemple.test', 'redirect' => '//exemple.test'],
]);

test('vérification publique : la réponse d’abord, puis les seuls champs publics', function (DutStatus $status, string $verdict) {
    $dut = ($this->at)($status, ['qr_token' => $token = Str::random(40), 'issued_at' => now()]);
    auth()->logout();

    foreach (['' => 'fr', '/en' => 'en'] as $prefix => $locale) {
        $response = $this->get("http://localhost{$prefix}/verifier/dut/{$token}")->assertOk()->assertDontSee('portail.')
            ->assertSee('<h1>'.__("portail.verify.{$verdict}", locale: $locale).'</h1>', false)
            ->assertSee(__('portail.verify.states.'.$status->value, locale: $locale))
            ->assertSeeInOrder([$dut->reference, '1234 AB 01', '5678 CD 01', 'Transporteur de test', 'Abidjan', 'Bouaké', '2026'])
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Cache-Control', 'no-store, private');
        foreach (['Chauffeur de test', '07 00 00 00 00', 'PERMIS-TEST', 'Ciment', '28000', $this->organization->legal_name] as $private) {
            $response->assertDontSee($private);
        }
    }
})->with([
    'émis' => [DutStatus::Issued, 'valid'],
    'en transit' => [DutStatus::InTransit, 'valid'],
    'livré' => [DutStatus::Delivered, 'invalid'],
    'annulé' => [DutStatus::Cancelled, 'invalid'],
]);

test('un code inconnu invite à la prudence, en 404', function (string $path, string $title, string $text) {
    ($this->at)(DutStatus::Draft);

    $this->get("http://localhost{$path}")->assertNotFound()->assertSee("<h1>{$title}</h1>", false)->assertSee($text)
        ->assertDontSee('vd-verdict--valid', false)->assertDontSee('DUT-2026-')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
})->with([
    ['/verifier/dut/inconnu', 'Document inconnu', 'Soyez prudent'],
    ['/verifier/dut/apercu', 'Document inconnu', 'Soyez prudent'],
    ['/en/verifier/dut/inconnu', 'Unknown document', 'Be careful'],
]);

test('la vérification est limitée, sans laisser croire à un document non valable', function () {
    $dut = ($this->at)(DutStatus::Issued);
    $url = "http://localhost/verifier/dut/{$dut->qr_token}";

    foreach (range(1, 60) as $ignored) {
        $this->get($url)->assertOk();
    }
    $this->get($url)->assertTooManyRequests()->assertSee('Trop de vérifications')->assertSee('Le document n’a pas été vérifié')
        ->assertDontSee('non valable')->assertHeader('Cache-Control', 'no-store, private');
});

test('l’adresse imprimée dans le QR code ouvre la vérification', function () {
    $dut = ($this->at)(DutStatus::Issued);

    $this->get($dut->verificationUrl())->assertOk()->assertSee('Document valable');
});
