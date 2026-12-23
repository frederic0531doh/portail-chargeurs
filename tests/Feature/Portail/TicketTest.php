<?php

use App\Actions\Ticket\AddTicketNote;
use App\Actions\Ticket\AnswerTicket;
use App\Enums\StaffRole;
use App\Enums\TicketStatus;
use App\Models\Organization;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const TICKETS_URL = 'http://localhost/espace/assistance';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2027-01-10 09:00:00');
    $this->seed(CatalogSeeder::class);
    Storage::fake('private');
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Cacao Export SARL']);
    $this->user = User::factory()->inOrganization($this->organization)->create(['name' => 'Aminata Koné']);
    $this->agent = User::factory()->staff(StaffRole::Support)->create(['name' => 'Agent Yao']);
    $this->actingAs($this->user);
    $this->ticket = fn (array $data = [], ?TicketStatus $status = null) => Ticket::factory()->openedBy($this->user, $this->organization)
        ->status($status ?? TicketStatus::Received)->create(['subject' => 'Tarif du BSC', 'body' => 'Quel est le tarif ?', ...$data]);
    $this->open = fn (array $data = []) => $this->post(TICKETS_URL.'/nouveau', [
        'organization' => $this->organization->uuid, 'service' => 'bsc', 'subject' => 'Pièce refusée', 'body' => 'Pourquoi ma facture est-elle refusée ?', ...$data,
    ]);
});

test('la liste montre les tickets de la structure active, filtrés par statut et par recherche', function () {
    ($this->ticket)(['subject' => 'Question sur le DUT', 'service_id' => Service::firstWhere('slug', 'dut')->id]);
    ($this->ticket)(['subject' => 'Carte du chargeur perdue'], TicketStatus::Resolved);
    ($this->ticket)(['subject' => 'Ancienne question'], TicketStatus::Closed);
    Ticket::factory()->openedBy(User::factory()->inOrganization()->create(), Organization::factory()->verified()->create())->create(['subject' => 'Ticket voisin']);
    Ticket::factory()->create(['subject' => 'Ticket invité']);

    $this->get(TICKETS_URL)->assertOk()
        ->assertSeeInOrder(['Assistance', 'Nouveau ticket', 'Mes tickets', 'Tous', 'En cours', 'Résolus', 'Clôturés'])
        ->assertSee('Question sur le DUT')->assertSee('DUT en ligne')->assertSee('Carte du chargeur perdue')->assertSee('Ancienne question')
        ->assertSee('TCK-2027-0000')->assertSee('Question générale')
        ->assertDontSee('Ticket voisin')->assertDontSee('Ticket invité')->assertDontSee('portail.');

    $this->get(TICKETS_URL.'?statut=resolus')->assertOk()->assertSee('Carte du chargeur perdue')->assertDontSee('Question sur le DUT')->assertDontSee('Ancienne question');
    $this->get(TICKETS_URL.'?statut=en-cours')->assertOk()->assertSee('Question sur le DUT')->assertDontSee('Carte du chargeur perdue');
    $this->get(TICKETS_URL.'?recherche=carte')->assertOk()->assertSee('1 ticket trouvé')->assertSee('Carte du chargeur perdue')->assertDontSee('Question sur le DUT');
    $this->get(TICKETS_URL.'?recherche=voisin')->assertOk()->assertSee('Aucun ticket ne correspond');
    $this->get(TICKETS_URL.'?statut=inconnu')->assertNotFound();
    $this->get('http://localhost/en/espace/assistance')->assertOk()->assertSee('My tickets')->assertSee('Resolved')->assertDontSee('portail.');
});

test('le menu compte les tickets reçus ou en cours de la structure', function () {
    ($this->ticket)();
    ($this->ticket)([], TicketStatus::InProgress);
    ($this->ticket)([], TicketStatus::Resolved);

    $this->get(TICKETS_URL)->assertSee('2 tickets en cours')->assertSee('aria-current="page"', false);
});

test('le chargeur ouvre un ticket sans pièce jointe : référence, fiche et message', function () {
    $this->get(TICKETS_URL.'/nouveau?service=dut')->assertOk()
        ->assertSee('Ticket ouvert au nom de Cacao Export SARL')->assertSee('<option value="dut" selected>', false)->assertSee('[à fournir]');

    $response = ($this->open)();
    $ticket = Ticket::query()->sole();

    $response->assertRedirect(TICKETS_URL.'/'.$ticket->uuid)->assertSessionHas('success', 'Votre ticket TCK-2027-00001 est envoyé. L’assistance de l’OIC vous répond ici et par e-mail.');
    expect($ticket)->organization_id->toBe($this->organization->id)->user_id->toBe($this->user->id)->name->toBe('Aminata Koné')
        ->service->slug->toBe('bsc')->hasAttachment()->toBeFalse();

    $this->get(TICKETS_URL.'/'.$ticket->uuid)->assertOk()
        ->assertSeeInOrder(['TCK-2027-00001', 'Pièce refusée', 'Reçu', 'Échanges', 'Vous', 'Pourquoi ma facture est-elle refusée ?', 'Répondre', 'Clôturer le ticket'])
        ->assertSee('BSC en ligne');
});

test('avec une pièce jointe, elle est enregistrée et se télécharge ; un fichier refusé rouvre le formulaire', function () {
    ($this->open)(['attachment' => uploadOf('facture.pdf')])->assertRedirect();
    $ticket = Ticket::query()->sole();
    expect($ticket->hasAttachment())->toBeTrue();

    $this->get(TICKETS_URL.'/'.$ticket->uuid)->assertSee('facture.pdf')->assertSee(TICKETS_URL.'/'.$ticket->uuid.'/piece-jointe', false);
    $this->get(TICKETS_URL.'/'.$ticket->uuid.'/piece-jointe')->assertOk()->assertDownload('facture.pdf');

    ($this->open)(['subject' => 'Faux fichier', 'attachment' => uploadOf('script.pdf', '<?php echo 1;')])
        ->assertRedirect(TICKETS_URL.'/nouveau');
    $this->get(TICKETS_URL.'/nouveau')->assertSee('aria-invalid="true"', false)->assertSee('Le fichier doit être un document PDF, JPG ou PNG valide.')->assertSee('Faux fichier');
    expect(Ticket::query()->count())->toBe(1);
});

test('la réponse du chargeur est ajoutée au fil ; une réponse rouvre un ticket résolu et l’écran le dit', function () {
    $ticket = ($this->ticket)([], TicketStatus::InProgress);
    app(AnswerTicket::class)->handle($ticket, $this->agent, 'Le tarif est indiqué sur la fiche.');

    $this->get(TICKETS_URL.'/'.$ticket->uuid)->assertSeeInOrder(['Quel est le tarif ?', 'Assistance OIC', 'Le tarif est indiqué sur la fiche.'])->assertDontSee('Agent Yao');

    $this->post(TICKETS_URL.'/'.$ticket->uuid.'/reponse', ['body' => 'Merci, et pour le DUT ?'])
        ->assertRedirect(TICKETS_URL.'/'.$ticket->uuid)->assertSessionHas('success', 'Votre réponse est envoyée.');
    $this->post(TICKETS_URL.'/'.$ticket->uuid.'/reponse', ['body' => ''])->assertSessionHasErrors('body');

    $ticket->forceFill(['status' => TicketStatus::Resolved, 'resolved_at' => now()])->save();
    $this->get(TICKETS_URL.'/'.$ticket->uuid)->assertSee('Résolu')->assertSee('votre réponse le rouvre');

    $this->post(TICKETS_URL.'/'.$ticket->uuid.'/reponse', ['body' => 'Ce n’est pas réglé.', 'attachment' => uploadOf('photo.png', pngBytes(), 'image/png')])
        ->assertSessionHas('success', "Votre réponse est envoyée\u{00A0}: le ticket est rouvert.");
    expect($ticket->fresh()->status)->toBe(TicketStatus::InProgress);
    $message = $ticket->visibleMessages()->latest('id')->first();
    $this->get(TICKETS_URL.'/'.$ticket->uuid)->assertSee('photo.png')->assertSee('En cours');
    $this->get(TICKETS_URL.'/'.$ticket->uuid.'/messages/'.$message->uuid.'/piece-jointe')->assertOk()->assertDownload('photo.png');
});

test('la clôture est définitive : ticket en lecture seule, plus de réponse', function () {
    $ticket = ($this->ticket)();

    $this->post(TICKETS_URL.'/'.$ticket->uuid.'/cloture')->assertRedirect(TICKETS_URL.'/'.$ticket->uuid)
        ->assertSessionHas('success', 'Le ticket '.$ticket->reference.' est clôturé.');
    expect($ticket->fresh()->status)->toBe(TicketStatus::Closed);

    $this->get(TICKETS_URL.'/'.$ticket->uuid)->assertOk()->assertSee('Clôturé')->assertSee('il reste consultable')
        ->assertSee('Ouvrir un nouveau ticket')->assertDontSee('Votre réponse')->assertDontSee('Clôturer le ticket')
        ->assertDontSee('action="'.TICKETS_URL.'/'.$ticket->uuid.'/reponse"', false);

    $this->post(TICKETS_URL.'/'.$ticket->uuid.'/reponse', ['body' => 'Encore une question'])->assertSessionHas('error', 'Ce ticket est clôturé : ouvrez un nouveau ticket.');
    expect($ticket->visibleMessages()->count())->toBe(0);
});

test('une note interne n’apparaît jamais, ni son texte ni sa pièce jointe', function () {
    $ticket = ($this->ticket)([], TicketStatus::InProgress);
    app(AddTicketNote::class)->handle($ticket, $this->agent, 'Note secrète : client difficile.');
    Storage::disk('private')->put('tickets/note.pdf', PDF_BYTES);
    $note = TicketMessage::factory()->for($ticket)->create(['body' => 'Autre note']);
    $note->forceFill(['is_internal' => true, 'attachment_path' => 'tickets/note.pdf', 'attachment_name' => 'note-interne.pdf'])->save();

    $this->get(TICKETS_URL.'/'.$ticket->uuid)->assertOk()->assertDontSee('Note secrète')->assertDontSee('Autre note')->assertDontSee('note-interne.pdf')->assertDontSee($note->uuid);
    $this->get(TICKETS_URL.'/'.$ticket->uuid.'/messages/'.$note->uuid.'/piece-jointe')->assertNotFound();
});

test('le ticket d’une autre structure ou d’un invité donne 404, pièces jointes comprises', function () {
    $neighbour = Ticket::factory()->openedBy($other = User::factory()->inOrganization()->create(), $other->organizations->first())->create();
    $guest = Ticket::factory()->create();

    foreach ([$neighbour, $guest] as $ticket) {
        $this->get(TICKETS_URL.'/'.$ticket->uuid)->assertNotFound();
        $this->get(TICKETS_URL.'/'.$ticket->uuid.'/piece-jointe')->assertNotFound();
        $this->post(TICKETS_URL.'/'.$ticket->uuid.'/reponse', ['body' => 'Intrus'])->assertNotFound();
        $this->post(TICKETS_URL.'/'.$ticket->uuid.'/cloture')->assertNotFound();
        expect($ticket->fresh()->status)->toBe(TicketStatus::Received);
    }
});

test('un invité est renvoyé vers la connexion', function () {
    auth()->logout();

    $this->get(TICKETS_URL)->assertRedirect('http://localhost/connexion');
});
