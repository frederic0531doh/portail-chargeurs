<?php

use App\Models\BscRequest;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const NOTIFICATIONS_URL = 'http://localhost/espace/notifications';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2027-01-10 09:00:00');
    $this->organization = Organization::factory()->verified()->create();
    $this->user = User::factory()->inOrganization($this->organization)->create();
    $this->actingAs($this->user);
    $this->notify = function (array $data, ?User $user = null, bool $read = false, int $minutesAgo = 0): string {
        $id = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $id, 'type' => 'App\\Notifications\\Test', 'notifiable_type' => 'user', 'notifiable_id' => ($user ?? $this->user)->id,
            'data' => json_encode($data), 'read_at' => $read ? now() : null, 'created_at' => now()->subMinutes($minutesAgo), 'updated_at' => now(),
        ]);

        return $id;
    };
});

test('la liste montre les notifications non lues par défaut, toutes sur demande, de tous les types', function () {
    $ticket = Ticket::factory()->openedBy($this->user, $this->organization)->create();
    $bsc = BscRequest::factory()->for($this->organization)->create();
    $payment = Payment::factory()->for($this->organization)->create(['payable_type' => $bsc->getMorphClass(), 'payable_id' => $bsc->id]);

    ($this->notify)(['type' => 'ticket', 'uuid' => $ticket->uuid, 'title' => 'Réponse de l’assistance', 'body' => 'Le tarif est sur la fiche.'], minutesAgo: 1);
    ($this->notify)(['type' => 'payment', 'uuid' => $payment->uuid, 'event' => 'refunded', 'title' => 'Paiement remboursé', 'body' => 'Virement VIR-001.'], minutesAgo: 2);
    ($this->notify)(['type' => 'broadcast', 'uuid' => (string) Str::uuid(), 'title' => 'Fermeture exceptionnelle', 'body' => 'Le guichet ferme à midi.'], minutesAgo: 3);
    ($this->notify)(['type' => 'bsc', 'uuid' => $bsc->uuid, 'title' => 'BSC validé'], read: true, minutesAgo: 4);
    ($this->notify)([], minutesAgo: 5);
    ($this->notify)(['type' => 'ticket', 'title' => 'Notification d’un autre compte'], User::factory()->inOrganization()->create());

    $this->get(NOTIFICATIONS_URL)->assertOk()
        ->assertSeeInOrder(['Notifications', 'Tout marquer comme lu', '4 notifications non lues', 'Non lues', 'Toutes'])
        ->assertSeeInOrder(['Assistance', 'Réponse de l’assistance', 'Le tarif est sur la fiche.', 'Paiement', 'Paiement remboursé', 'Virement VIR-001.', 'Message de l’OIC', 'Fermeture exceptionnelle', 'Notification'])
        ->assertDontSee('BSC validé')->assertDontSee('Notification d’un autre compte')->assertDontSee('portail.');

    $this->get(NOTIFICATIONS_URL.'?filtre=toutes')->assertOk()->assertSee('BSC validé')->assertDontSee('Notification d’un autre compte');
    $this->get(NOTIFICATIONS_URL.'?filtre=inconnu')->assertNotFound();
    $this->get('http://localhost/en/espace/notifications')->assertOk()->assertSee('Mark all as read')->assertSee('Message from the OIC')->assertDontSee('portail.');
});

test('ouvrir une notification la marque comme lue et mène à son objet', function () {
    $ticket = Ticket::factory()->openedBy($this->user, $this->organization)->create();
    $bsc = BscRequest::factory()->for($this->organization)->create();
    $payment = Payment::factory()->for($this->organization)->create(['payable_type' => $bsc->getMorphClass(), 'payable_id' => $bsc->id]);
    $forTicket = ($this->notify)(['type' => 'ticket', 'uuid' => $ticket->uuid, 'title' => 'Réponse']);
    $forRefund = ($this->notify)(['type' => 'payment', 'uuid' => $payment->uuid, 'event' => 'refunded', 'title' => 'Remboursé']);
    $broadcast = ($this->notify)(['type' => 'broadcast', 'uuid' => (string) Str::uuid(), 'title' => 'Message']);

    $this->get(NOTIFICATIONS_URL.'/'.$forTicket)->assertRedirect('http://localhost/espace/assistance/'.$ticket->uuid);
    $this->get(NOTIFICATIONS_URL.'/'.$forRefund)->assertRedirect('http://localhost/espace/bsc/'.$bsc->uuid);
    expect($this->user->unreadNotifications()->count())->toBe(1);

    // Message de l'OIC : rien à ouvrir, seulement « Marquer comme lue ».
    $this->get(NOTIFICATIONS_URL)->assertDontSee(NOTIFICATIONS_URL.'/'.$broadcast.'"', false)->assertSee('Marquer comme lue');
    $this->post(NOTIFICATIONS_URL.'/'.$broadcast.'/lecture')->assertSessionHas('success', 'Notification marquée comme lue.');
    expect($this->user->unreadNotifications()->count())->toBe(0);
});

test('tout marquer comme lu, et le compteur de la cloche suit', function () {
    foreach (range(1, 3) as $i) {
        ($this->notify)(['type' => 'notice', 'title' => "Avis {$i}"]);
    }
    $other = User::factory()->inOrganization()->create();
    ($this->notify)(['type' => 'notice', 'title' => 'Avis voisin'], $other);

    $this->get(NOTIFICATIONS_URL)->assertSee('Notifications, 3 non lues');

    $this->post(NOTIFICATIONS_URL.'/lecture')->assertRedirect(NOTIFICATIONS_URL)->assertSessionHas('success', 'Toutes les notifications sont marquées comme lues.');
    $this->get(NOTIFICATIONS_URL)->assertSee('Notifications, aucune non lue')->assertSee('Aucune notification non lue')->assertDontSee('Tout marquer comme lu');
    expect($other->unreadNotifications()->count())->toBe(1);
});

test('la notification d’une autre personne donne 404', function () {
    $id = ($this->notify)(['type' => 'notice', 'title' => 'Avis voisin'], User::factory()->inOrganization()->create());

    $this->get(NOTIFICATIONS_URL.'/'.$id)->assertNotFound();
    $this->post(NOTIFICATIONS_URL.'/'.$id.'/lecture')->assertNotFound();
});
