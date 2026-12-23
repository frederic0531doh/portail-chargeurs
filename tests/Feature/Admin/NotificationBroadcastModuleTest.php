<?php

use App\Enums\StaffRole;
use App\Models\ActivityLog;
use App\Models\NotificationBroadcast;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Notice\BroadcastMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2027-01-10 09:00:00');
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Ivoire Négoce']);
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->editor = confirmedAgent(StaffRole::Editor);
    $this->message = ['title_fr' => 'Fermeture exceptionnelle', 'body_fr' => 'Le guichet sera fermé lundi.', 'channels' => ['push', 'mail']];
});

test('le formulaire annonce le nombre indicatif de destinataires et rappelle que l’envoi est définitif', function () {
    $this->actingAs($this->editor)->get(route('admin.notifications.index'))->assertOk()
        ->assertSee('Tous les chargeurs')->assertSee('(1 chargeur)')->assertSee('Ivoire Négoce')
        ->assertSee('L’envoi est immédiat et définitif')->assertSee('Aucun envoi pour l’instant.');
});

test('envoi ciblé à une structure : enregistré, journalisé, envoyé, puis visible dans l’historique et sa fiche', function () {
    User::factory()->inOrganization()->create();

    $this->actingAs($this->editor)->post(route('admin.notifications.store'), [...$this->message, 'target' => 'organization', 'organization' => $this->organization->uuid])
        ->assertRedirect()->assertSessionHas('success');

    $broadcast = NotificationBroadcast::query()->sole();
    expect($broadcast)->recipients->toBe(1)->sent_by->toBe($this->editor->id)->title_en->toBeNull()->completed_at->not->toBeNull()
        ->and(ActivityLog::query()->where('action', 'notification_broadcast.sent')->where('user_id', $this->editor->id)->exists())->toBeTrue();
    Notification::assertSentTo($this->owner, BroadcastMessage::class);
    Notification::assertSentTimes(BroadcastMessage::class, 1);

    $this->get(route('admin.notifications.index'))->assertSee('Fermeture exceptionnelle')->assertSee($this->editor->name)
        ->assertSee('Une structure : Ivoire Négoce', false)->assertSee('Notification push, E-mail')->assertSee('Terminé');
    $this->get(route('admin.notifications.show', $broadcast))->assertOk()->assertSee('Le guichet sera fermé lundi.')
        ->assertSee('Non fourni : le texte français a été envoyé.');
});

test('envoi : champs obligatoires et canal valide', function () {
    $this->actingAs($this->editor)->post(route('admin.notifications.store'), ['title_fr' => '', 'body_fr' => str_repeat('a', 1001), 'channels' => ['sms'], 'target' => 'profile'])
        ->assertSessionHasErrors(['title_fr', 'body_fr', 'channels.0', 'profile']);

    expect(NotificationBroadcast::query()->count())->toBe(0);
});

test('aucun destinataire : refus en flash, rien n’est enregistré', function () {
    $this->actingAs($this->editor)->post(route('admin.notifications.store'), [...$this->message, 'target' => 'profile', 'profile' => 'carrier'])
        ->assertRedirect(route('admin.notifications.index'))->assertSessionHas('error', __('domain.broadcast_no_recipients'));

    expect(NotificationBroadcast::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('rôles : finance, assistance et instructeur BSC reçoivent 403 ; un invité est redirigé ; le super administrateur accède', function () {
    $broadcast = NotificationBroadcast::factory()->create();

    foreach ([StaffRole::Finance, StaffRole::Support, StaffRole::BscOfficer] as $role) {
        $this->actingAs(confirmedAgent($role));
        $this->get(route('admin.notifications.index'))->assertForbidden();
        $this->get(route('admin.notifications.show', $broadcast))->assertForbidden();
        $this->post(route('admin.notifications.store'), [...$this->message, 'target' => 'all'])->assertForbidden();
    }

    auth()->logout();
    $this->get(route('admin.notifications.index'))->assertRedirect(route('admin.login'));
    $this->actingAs(confirmedAgent(StaffRole::SuperAdmin))->get(route('admin.notifications.index'))->assertOk();
});
