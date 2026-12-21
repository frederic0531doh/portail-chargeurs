<?php

use App\Enums\FreightCapacityStatus;
use App\Enums\FreightOfferStatus;
use App\Enums\FreightProposalStatus;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\TruckType;
use App\Models\FreightCapacity;
use App\Models\FreightOffer;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Freight\FreightUpdated;
use App\Support\Admin\DashboardData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Structure Exemple']);
    $this->member = User::factory()->inOrganization($this->organization, OrganizationRole::Owner)->create();
});

function actingFreightManager(): User
{
    test()->actingAs($manager = confirmedAgent(StaffRole::FreightManager));

    return $manager;
}

/** Offre de la structure du test. */
function adminFreightOffer(FreightOfferStatus $status = FreightOfferStatus::Open, array $data = []): FreightOffer
{
    return freightOfferAt($status, test()->organization, $data);
}

function adminFreightCapacity(FreightCapacityStatus $status = FreightCapacityStatus::Open, array $data = []): FreightCapacity
{
    return FreightCapacity::factory()->create(['status' => $status, ...$data]);
}

/** @return list<string> références de la liste, dans l'ordre de la page */
function adminFreightList(string $query = ''): array
{
    preg_match_all('/<th scope="row".*?>\s*(FRET-[\w-]+)\s*<\/a>/s', test()->get('/admin/fret'.$query)->assertOk()->getContent(), $matches);

    return $matches[1];
}

/** @return list<list<string>> lignes du CSV, sans l'en-tête */
function adminFreightCsv(string $url): array
{
    $response = test()->get($url)->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    $lines = array_map(fn (string $line) => str_getcsv($line, ';', '"', ''), array_filter(explode("\n", $response->streamedContent())));

    expect($lines[0][0])->toStartWith("\u{FEFF}");

    return array_slice($lines, 1);
}

test('seul un gestionnaire de la Bourse de Fret ouvre le module et retire', function (?StaffRole $role) {
    $offer = adminFreightOffer();
    $capacity = adminFreightCapacity();
    $this->actingAs($role ? confirmedAgent($role) : $this->member);

    foreach (['/admin/fret', '/admin/fret/export', '/admin/fret/statistiques', route('admin.freight.show', $offer), '/admin/fret/camions', '/admin/fret/camions/export', route('admin.freight.capacities.show', $capacity)] as $page) {
        $this->get($page)->assertForbidden();
    }
    $this->post(route('admin.freight.moderate', $offer), ['reason' => 'Motif'])->assertForbidden();
    $this->post(route('admin.freight.capacities.moderate', $capacity), ['reason' => 'Motif'])->assertForbidden();

    expect($offer->fresh()->status)->toBe(FreightOfferStatus::Open)
        ->and($capacity->fresh()->status)->toBe(FreightCapacityStatus::Open);
    Notification::assertNothingSent();
})->with([...collect(StaffRole::cases())->reject(fn ($role) => in_array($role, [StaffRole::SuperAdmin, StaffRole::FreightManager], true))->mapWithKeys(fn ($role) => [$role->value => [$role]])->all(), 'chargeur' => [null]]);

test('la liste montre les offres publiées, les plus récentes en tête, sans les brouillons', function () {
    adminFreightOffer(data: ['reference' => 'FRET-ANCIENNE', 'published_at' => now()->subDays(5), 'pickup_date' => now()->addDays(9)]);
    adminFreightOffer(FreightOfferStatus::Awarded, ['reference' => 'FRET-RECENTE', 'published_at' => now()->subDay(), 'pickup_date' => now()->addDays(2)]);
    adminFreightOffer(FreightOfferStatus::Draft, ['reference' => 'FRET-BROUILLON']);
    adminFreightOffer(FreightOfferStatus::Cancelled, ['reference' => 'FRET-JAMAIS-PUBLIEE', 'published_at' => null]);
    $this->actingAs(confirmedAgent(StaffRole::SuperAdmin));

    expect(adminFreightList())->toBe(['FRET-RECENTE', 'FRET-ANCIENNE'])
        ->and(adminFreightList('?tri=published_at&sens=asc'))->toBe(['FRET-ANCIENNE', 'FRET-RECENTE'])
        ->and(adminFreightList('?tri=pickup_date&sens=desc'))->toBe(['FRET-ANCIENNE', 'FRET-RECENTE'])
        ->and(adminFreightList('?statut=awarded'))->toBe(['FRET-RECENTE'])
        ->and(adminFreightList('?statut=draft&tri=mot&q[]=x&camion=avion'))->toHaveCount(2);
    $this->get('/admin/fret')->assertViewHas('counts', ['open' => 1, 'awarded' => 1]);
    $this->get('/admin')->assertSeeHtml('href="'.route('admin.freight.index').'"');
    $this->get('/admin/fret?q=introuvable')->assertSee('Aucune offre ne correspond à ces critères.');
});

test('la recherche trouve une référence, une structure, un trajet ou une marchandise, et se filtre', function (string $query, array $expected) {
    adminFreightOffer(data: ['reference' => 'FRET-UN', 'destination' => 'Korhogo', 'goods_type' => 'Cacao', 'truck_type' => TruckType::Tanker, 'published_at' => '2026-12-10 12:00:00']);
    freightOfferAt(FreightOfferStatus::Expired, Organization::factory()->verified()->create(['legal_name' => 'Négoce_Sud']), ['reference' => 'FRET-DEUX', 'published_at' => '2026-12-12 12:00:00']);
    actingFreightManager();

    expect(adminFreightList($query))->toBe($expected);
})->with([
    'référence' => ['?q=fret-deux', ['FRET-DEUX']],
    'structure' => ['?q=Négoce', ['FRET-DEUX']],
    'destination' => ['?q=korhogo', ['FRET-UN']],
    'marchandise' => ['?q=cacao', ['FRET-UN']],
    'caractère spécial seul' => ['?q=_', ['FRET-DEUX']],
    'type de camion' => ['?camion=tanker', ['FRET-UN']],
    'période' => ['?du=2026-12-11&au=2026-12-12', ['FRET-DEUX']],
    'date illisible' => ['?du=2026-02-31', ['FRET-DEUX', 'FRET-UN']],
]);

test('la fiche montre l’offre, la structure et les propositions', function () {
    $offer = adminFreightOffer(FreightOfferStatus::Awarded, ['goods_description' => 'Sacs de 50 kg', 'budget_xof' => 1250000, 'weight_t' => 12.5]);
    [$carrier] = carrierWithMember();
    [$other] = carrierWithMember();
    $won = proposalOn($offer, $carrier, ['price_xof' => 900000, 'trucks_count' => 2, 'message' => 'Départ possible lundi', 'status' => FreightProposalStatus::Accepted]);
    proposalOn($offer, $other, ['price_xof' => 950000, 'status' => FreightProposalStatus::Rejected]);
    $offer->forceFill(['awarded_proposal_id' => $won->id])->save();
    actingFreightManager();

    $this->get(route('admin.freight.show', $offer))->assertOk()
        ->assertSee(['Structure Exemple', 'San Pedro', 'Man', 'Ciment en sacs', 'Sacs de 50 kg', "12,50\u{00A0}t", 'Plateau', "1\u{00A0}250\u{00A0}000\u{00A0}FCFA",
            'Propositions (2)', $carrier->legal_name, "900\u{00A0}000\u{00A0}FCFA", 'Départ possible lundi', 'Retenue', $other->legal_name, 'Refusée'])
        ->assertSee('L’offre est attribuée : elle n’est plus sur la place de marché.')
        ->assertDontSeeHtml('data-dialog-open="action-moderate"')
        ->assertDontSeeHtml('href="'.route('admin.organizations.show', $this->organization).'"');
});

test('un brouillon est introuvable', function (FreightOfferStatus $status) {
    $offer = adminFreightOffer($status, ['published_at' => null]);
    actingFreightManager();

    $this->get(route('admin.freight.show', $offer))->assertNotFound();
    $this->post(route('admin.freight.moderate', $offer), ['reason' => 'Motif'])->assertNotFound();
    $this->get('/admin/recherche?q='.$offer->reference)->assertSee('Aucun dossier trouvé');
    expect($offer->fresh()->status)->toBe($status);
})->with([FreightOfferStatus::Draft, FreightOfferStatus::Cancelled]);

test('une offre ouverte est retirée avec un motif, transmis à la structure, et ses propositions refusées', function () {
    $colleague = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    [$carrier, $carrierMember] = carrierWithMember();
    $offer = adminFreightOffer();
    $proposal = proposalOn($offer, $carrier);
    $manager = actingFreightManager();
    $page = route('admin.freight.show', $offer);

    $this->get($page)->assertSee(['Le retrait est définitif', 'aux membres actifs de la structure'])->assertSeeHtml('data-dialog-open="action-moderate"');
    $this->post(route('admin.freight.moderate', $offer), ['reason' => 'Offre en double'])->assertRedirect($page)->assertSessionHas('success');

    expect($offer->fresh())->status->toBe(FreightOfferStatus::Cancelled)->cancellation_reason->toBe('Offre en double')
        ->and($offer->statusHistories()->first())->comment->toBe('Offre en double')->user_id->toBe($manager->id)
        ->and($proposal->fresh()->status)->toBe(FreightProposalStatus::Rejected);
    Notification::assertSentTo([$this->member, $colleague], FreightUpdated::class, fn ($notification) => $notification->event === 'offer_moderated' && $notification->reason === 'Offre en double');
    Notification::assertSentTo($carrierMember, FreightUpdated::class, fn ($notification) => $notification->event === 'proposal_rejected');
    $this->get($page)->assertSee(['Offre retirée de la place de marché par l’OIC', 'Motif : Offre en double', 'Le retrait est définitif.'])
        ->assertDontSeeHtml('data-dialog-open="action-moderate"');
    expect(adminFreightList())->toBe([$offer->reference]);
    $this->get('/admin/fret')->assertSee('Retirée par l’OIC');
});

test('un retrait sans motif est refusé, et la modale se rouvre', function () {
    $offer = adminFreightOffer();
    actingFreightManager();
    $page = route('admin.freight.show', $offer);

    $this->from($page)->post(route('admin.freight.moderate', $offer), ['reason' => '  ', '_action' => 'moderate'])->assertRedirect($page);
    expect($offer->fresh()->status)->toBe(FreightOfferStatus::Open)
        ->and($this->get($page)->assertSee('Le champ motif est obligatoire.')->getContent())->toMatch('/<dialog id="action-moderate"[^>]*data-dialog-auto/');
    Notification::assertNothingSent();
});

test('une offre qui n’est plus ouverte ne se retire pas', function (FreightOfferStatus $status, string $text) {
    $offer = adminFreightOffer($status);
    actingFreightManager();

    $this->get(route('admin.freight.show', $offer))->assertSee($text)->assertDontSeeHtml('data-dialog-open="action-moderate"');
    $this->post(route('admin.freight.moderate', $offer), ['reason' => 'Motif'])->assertRedirect(route('admin.freight.show', $offer))->assertSessionHas('error');
    expect($offer->fresh())->status->toBe($status)->cancellation_reason->toBeNull();
    Notification::assertNothingSent();
})->with([
    [FreightOfferStatus::Awarded, 'L’offre est attribuée'],
    [FreightOfferStatus::Closed, 'L’offre est clôturée'],
    [FreightOfferStatus::Expired, 'L’offre a expiré'],
    [FreightOfferStatus::Cancelled, 'L’offre a été annulée par la structure.'],
]);

test('une offre ouverte dont la clôture est passée se retire encore, avec un avertissement', function () {
    $offer = adminFreightOffer(data: ['closing_at' => now()->subHour()]);
    actingFreightManager();

    $this->get(route('admin.freight.show', $offer))->assertSee('La date de clôture est passée')->assertSeeHtml('data-dialog-open="action-moderate"');
});

test('la liste des camions se filtre, et la fiche se retire avec un motif transmis au transporteur', function () {
    [$carrier, $carrierMember] = carrierWithMember();
    $capacity = adminFreightCapacity(data: ['organization_id' => $carrier->id, 'origin' => 'Bouaké', 'destination' => 'Abidjan', 'trucks_count' => 3]);
    adminFreightCapacity(FreightCapacityStatus::Taken, ['origin' => 'Korhogo', 'truck_type' => TruckType::Reefer]);
    actingFreightManager();

    $this->get('/admin/fret/camions')->assertOk()->assertSee(['Bouaké', 'Korhogo', $carrier->legal_name, '3 × Plateau'])
        ->assertSeeHtml('href="'.route('admin.freight.capacities.show', $capacity).'"');
    $this->get('/admin/fret/camions?statut=taken')->assertSee('Korhogo')->assertDontSee('Bouaké');
    $this->get('/admin/fret/camions?camion=reefer')->assertSee('Korhogo')->assertDontSee('Bouaké');
    $this->get('/admin/fret/camions?q='.urlencode($carrier->legal_name))->assertSee('Bouaké')->assertDontSee('Korhogo');

    $page = route('admin.freight.capacities.show', $capacity);
    $this->get($page)->assertOk()->assertSee(['Camions de '.$carrier->legal_name, 'Bouaké', 'Abidjan', 'Sans date de fin'])->assertSeeHtml('data-dialog-open="action-moderate"');

    $this->from($page)->post(route('admin.freight.capacities.moderate', $capacity), ['reason' => ''])->assertRedirect($page)->assertSessionHasErrors('reason');
    expect($capacity->fresh()->status)->toBe(FreightCapacityStatus::Open);
    Notification::assertNothingSent();

    $this->post(route('admin.freight.capacities.moderate', $capacity), ['reason' => 'Annonce trompeuse'])->assertRedirect($page)->assertSessionHas('success');
    expect($capacity->fresh())->status->toBe(FreightCapacityStatus::Cancelled)->cancellation_reason->toBe('Annonce trompeuse');
    Notification::assertSentTo($carrierMember, FreightUpdated::class, fn ($notification) => $notification->event === 'capacity_moderated' && $notification->reason === 'Annonce trompeuse');
    $this->get($page)->assertSee(['Camions retirés de la place de marché par l’OIC', 'Motif : Annonce trompeuse'])->assertDontSeeHtml('data-dialog-open="action-moderate"');
});

test('des camions qui ne sont plus disponibles ne se retirent pas', function (FreightCapacityStatus $status, string $text) {
    $capacity = adminFreightCapacity($status);
    actingFreightManager();

    $this->get(route('admin.freight.capacities.show', $capacity))->assertSee($text)->assertDontSeeHtml('data-dialog-open="action-moderate"');
    $this->post(route('admin.freight.capacities.moderate', $capacity), ['reason' => 'Motif'])->assertSessionHas('error');
    expect($capacity->fresh())->status->toBe($status)->cancellation_reason->toBeNull();
    Notification::assertNothingSent();
})->with([
    [FreightCapacityStatus::Taken, 'ne sont plus disponibles'],
    [FreightCapacityStatus::Expired, 'La période de disponibilité est terminée.'],
]);

test('les exports reprennent les filtres et neutralisent les formules', function () {
    adminFreightOffer(data: ['reference' => 'FRET-EXPORT', 'goods_type' => '=HYPERLINK("x")', 'weight_t' => 12.5]);
    adminFreightOffer(FreightOfferStatus::Expired, ['reference' => 'FRET-EXPIREE']);
    adminFreightOffer(FreightOfferStatus::Draft, ['reference' => 'FRET-BROUILLON']);
    adminFreightCapacity(data: ['origin' => 'Bouaké', 'capacity_t' => 30]);
    adminFreightCapacity(FreightCapacityStatus::Taken, ['origin' => 'Korhogo']);
    actingFreightManager();

    $this->get('/admin/fret?statut=open')->assertSeeHtml('href="'.route('admin.freight.export', ['statut' => 'open']).'"');

    $rows = adminFreightCsv('/admin/fret/export?statut=open');
    expect($rows)->toHaveCount(1)
        ->and($rows[0])->sequence(
            fn ($cell) => $cell->toBe('FRET-EXPORT'), fn ($cell) => $cell->toBe('Structure Exemple'), fn ($cell) => $cell->toBe('San Pedro'),
            fn ($cell) => $cell->toBe('Man'), fn ($cell) => $cell->toBe("'=HYPERLINK(\"x\")"), fn ($cell) => $cell->toBe('12,5'), fn ($cell) => $cell->toBe('Plateau'),
            fn ($cell) => $cell->not->toBeEmpty(), fn ($cell) => $cell->not->toBeEmpty(), fn ($cell) => $cell->not->toBeEmpty(),
            fn ($cell) => $cell->toBe('Ouverte'), fn ($cell) => $cell->toBe('Non'), fn ($cell) => $cell->toBe('0'),
        )
        ->and(array_column(adminFreightCsv('/admin/fret/export'), 0))->toEqualCanonicalizing(['FRET-EXPORT', 'FRET-EXPIREE'])
        ->and(array_column(adminFreightCsv('/admin/fret/camions/export?statut=open'), 1))->toBe(['Bouaké']);
});

test('les statistiques comptent les offres publiées et le taux d’attribution', function () {
    $open = adminFreightOffer(data: ['published_at' => '2026-12-10 10:00:00']);
    adminFreightOffer(FreightOfferStatus::Awarded, ['published_at' => '2026-12-10 10:00:00', 'truck_type' => TruckType::Tanker]);
    adminFreightOffer(FreightOfferStatus::Closed, ['published_at' => '2026-12-10 10:00:00']);
    adminFreightOffer(FreightOfferStatus::Expired, ['published_at' => '2026-12-10 10:00:00']);
    adminFreightOffer(FreightOfferStatus::Cancelled, ['published_at' => '2026-12-10 10:00:00', 'cancellation_reason' => 'Retrait']);
    adminFreightOffer(FreightOfferStatus::Awarded, ['published_at' => '2026-11-01 10:00:00']);
    adminFreightOffer(FreightOfferStatus::Draft);
    [$carrier] = carrierWithMember();
    proposalOn($open, $carrier);
    proposalOn($open, Organization::factory()->verified()->carrier()->create());
    adminFreightCapacity(data: ['trucks_count' => 4]);
    actingFreightManager();

    $all = $this->get('/admin/fret/statistiques')->assertOk()->assertSee('Toutes les offres publiées')->viewData('stats');
    expect($all)->offers->toBe(6)->awarded->toBe(3)->decided->toBe(5)->rate->toEqual(60)->moderated->toBe(1)->proposals->toBe(2)
        ->marketplace->toBe(1)->capacities->toBe(1)->trucks->toBe(4);

    $december = $this->get('/admin/fret/statistiques?du=2026-12-01&au=2026-12-31')->assertSee(['Offres publiées du 01/12/2026 au 31/12/2026', "50\u{202F}%"])->viewData('stats');
    expect($december)->offers->toBe(5)->awarded->toBe(2)->decided->toBe(4)->rate->toEqual(50)
        ->and(collect($december['by_truck'])->firstWhere('type', TruckType::Tanker))->offers->toBe(1)->rate->toEqual(100);

    expect($this->get('/admin/fret/statistiques?du=2027-01-01')->viewData('stats'))->offers->toBe(0)->rate->toBeNull();
});

test('la recherche globale et le tableau de bord mènent au module, pour le seul gestionnaire', function () {
    $offer = adminFreightOffer();
    $manager = actingFreightManager();

    $this->get('/admin/recherche?q='.$offer->reference)->assertSeeHtml('href="'.route('admin.freight.show', $offer).'"');
    expect(collect(app(DashboardData::class)->stats($manager))->pluck('value', 'label')->all())->toBe(['Offres de fret ouvertes' => 1]);

    $this->actingAs(confirmedAgent(StaffRole::DutOfficer))->get('/admin/recherche?q='.$offer->reference)
        ->assertSee('Aucun dossier trouvé')->assertDontSeeHtml('href="'.route('admin.freight.show', $offer).'"');
});
