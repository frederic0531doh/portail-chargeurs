<?php

use App\Enums\OrganizationDocumentKind;
use App\Enums\OrganizationRole;
use App\Enums\ReviewStatus;
use App\Enums\VerificationStatus;
use App\Models\Organization;
use App\Models\OrganizationDocument;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\Organization\MemberInvited;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const STRUCTURE = 'http://localhost/espace/structure';
const STRUCTURE_EN = 'http://localhost/en/espace/structure';

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('private');
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Cacao Export', 'phone' => '+225 01 02 03 04 05', 'email' => 'contact@example.com']);
    $this->owner = User::factory()->inOrganization($this->organization)->create(['name' => 'Awa Titulaire']);
    $this->actingAs($this->owner);
    $this->url = STRUCTURE.'/'.$this->organization->uuid;

    $this->as = function (OrganizationRole $role) {
        $member = User::factory()->inOrganization($this->organization, $role)->create();
        $this->actingAs($member);

        return $member;
    };
    $this->status = fn (VerificationStatus $status, ?string $reason = null) => $this->organization->forceFill(['verification_status' => $status, 'rejection_reason' => $reason])->save();
    $this->document = function (ReviewStatus $status = ReviewStatus::Pending, array $data = [], ?Organization $organization = null) {
        $document = OrganizationDocument::factory()->for($organization ?? $this->organization)->create($data);
        $document->forceFill(['status' => $status, 'comment' => $status === ReviewStatus::Rejected ? 'Copie <floue>' : null])->save();
        Storage::disk('private')->put($document->path, 'x');

        return $document;
    };
    $this->pdf = fn (string $name = 'rccm.pdf') => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");
    $this->identity = fn (array $data = []) => [...$this->organization->only(['legal_name', 'ncc', 'rccm']), 'profile' => 'importer', ...$data];
    /** Formulaires de la page, sans ceux du menu : premier mot de l'adresse. */
    $this->forms = function () {
        preg_match_all('~<form method="post" action="'.preg_quote($this->url, '~').'/([a-z]+)~', $this->get(STRUCTURE)->assertOk()->getContent(), $found);

        return array_values(array_unique($found[1]));
    };
});

dataset('langues de la structure', ['fr' => [STRUCTURE, 'fr'], 'en' => [STRUCTURE_EN, 'en']]);

test('chaque rôle et chaque statut a ses formulaires, ou une explication', function (OrganizationRole $role, VerificationStatus $status, array $forms, array $texts) {
    ($this->document)();
    ($this->as)($role);
    ($this->status)($status, $status === VerificationStatus::Rejected ? 'RCCM <illisible>' : null);

    expect(($this->forms)())->toEqualCanonicalizing($forms);
    foreach (['fr' => STRUCTURE, 'en' => STRUCTURE_EN] as $locale => $url) {
        $page = $this->get($url)->assertSee(__('enums.verification_status.'.$status->value, locale: $locale))->assertDontSee('portail.organization');
        foreach ($texts as $key) {
            $page->assertSee(__('portail.organization.'.$key, locale: $locale));
        }
        $status === VerificationStatus::Rejected ? $page->assertSee('RCCM <illisible>') : $page->assertDontSee('illisible');
    }
})->with([
    'titulaire, vérifiée' => [OrganizationRole::Owner, VerificationStatus::Verified, ['informations', 'coordonnees', 'pieces', 'membres', 'invitations', 'depart'], ['next.verified', 'identity.warning']],
    'titulaire, en attente' => [OrganizationRole::Owner, VerificationStatus::Pending, ['coordonnees', 'pieces', 'membres', 'invitations', 'depart'], ['next.pending', 'identity.locked.pending']],
    'titulaire, refusée' => [OrganizationRole::Owner, VerificationStatus::Rejected, ['renvoi', 'coordonnees', 'pieces', 'membres', 'invitations', 'depart'], ['next.resubmit', 'identity.resubmit_text']],
    'titulaire, suspendue' => [OrganizationRole::Owner, VerificationStatus::Suspended, ['membres', 'invitations', 'depart'], ['next.suspended', 'identity.locked.suspended', 'contact.suspended', 'documents.suspended']],
    'gestionnaire, vérifiée' => [OrganizationRole::Manager, VerificationStatus::Verified, ['coordonnees', 'pieces', 'depart'], ['identity.locked.verified', 'members.member']],
    'gestionnaire, refusée' => [OrganizationRole::Manager, VerificationStatus::Rejected, ['renvoi', 'coordonnees', 'pieces', 'depart'], ['next.resubmit', 'members.member']],
    'agent, vérifiée' => [OrganizationRole::Agent, VerificationStatus::Verified, ['depart'], ['identity.locked.verified', 'contact.member', 'documents.member', 'members.member']],
    'agent, refusée' => [OrganizationRole::Agent, VerificationStatus::Rejected, ['depart'], ['next.rejected', 'identity.locked.rejected', 'documents.member']],
]);

test('un agent ne voit ni les pièces, ni les membres, ni les invitations', function () {
    ($this->document)(data: ['original_name' => 'identite.pdf']);
    OrganizationInvitation::factory()->for($this->organization)->create(['email' => 'invite@example.com']);
    ($this->as)(OrganizationRole::Agent);

    $this->get(STRUCTURE)->assertDontSee('identite.pdf')->assertDontSee($this->owner->email)->assertDontSee('invite@example.com');
});

test('les envois d’un membre sans droit sont refusés', function () {
    $document = ($this->document)();
    ($this->as)(OrganizationRole::Agent);

    $this->put($this->url.'/coordonnees', ['city' => 'Bouaké'])->assertForbidden();
    $this->put($this->url.'/informations')->assertForbidden();
    $this->post($this->url.'/renvoi')->assertForbidden();
    $this->post($this->url.'/pieces')->assertForbidden();
    $this->get($this->url.'/pieces/'.$document->uuid)->assertForbidden();
    $this->delete($this->url.'/pieces/'.$document->uuid)->assertForbidden();
    $this->post($this->url.'/invitations')->assertForbidden();
    $this->put($this->url.'/membres/'.$this->owner->uuid)->assertForbidden();
    $this->delete($this->url.'/membres/'.$this->owner->uuid)->assertForbidden();
});

test('une autre structure, ses pièces, ses membres et ses invitations sont introuvables', function () {
    $other = Organization::factory()->verified()->create();
    $document = ($this->document)(organization: $other);
    $member = User::factory()->inOrganization($other)->create();
    $invitation = OrganizationInvitation::factory()->for($other)->create();

    foreach ([STRUCTURE.'/'.$other->uuid, $this->url] as $base) {
        $this->get("{$base}/pieces/{$document->uuid}")->assertNotFound();
        $this->post("{$base}/pieces/{$document->uuid}/remplacement", ['file' => ($this->pdf)()])->assertNotFound();
        $this->delete("{$base}/pieces/{$document->uuid}")->assertNotFound();
        $this->put("{$base}/membres/{$member->uuid}", ['role' => 'agent'])->assertNotFound();
        $this->delete("{$base}/membres/{$member->uuid}")->assertNotFound();
        $this->post("{$base}/invitations/{$invitation->uuid}/renvoi")->assertNotFound();
        $this->delete("{$base}/invitations/{$invitation->uuid}")->assertNotFound();
    }
    foreach (['coordonnees' => 'put', 'informations' => 'put', 'renvoi' => 'post', 'depart' => 'post', 'pieces' => 'post', 'invitations' => 'post'] as $path => $method) {
        $this->{$method}(STRUCTURE.'/'.$other->uuid.'/'.$path)->assertNotFound();
    }
});

test('les coordonnées se modifient ; une erreur ne remplit pas le formulaire d’invitation', function () {
    $send = fn (array $data) => $this->from(STRUCTURE)->put($this->url.'/coordonnees', ['formulaire' => 'contact', ...$data])->assertRedirect(STRUCTURE);

    $send(['address' => '', 'city' => 'San Pedro', 'phone' => '+225 07 08 09 10 11', 'email' => 'Nouveau@example.com'])->assertSessionHas('success');
    expect($this->organization->fresh())->city->toBe('San Pedro')->address->toBeNull()->email->toBe('nouveau@example.com')->verification_status->toBe(VerificationStatus::Verified);

    $send(['city' => 'Man', 'phone' => 'x', 'email' => 'mauvais']);
    $html = $this->get(STRUCTURE)->assertSee('id="f-phone-erreur"', false)->assertSee('id="f-email-erreur"', false)->assertDontSee('id="f-invite-email-erreur"', false)->getContent();
    expect(substr_count($html, 'value="mauvais"'))->toBe(1);
});

test('une information contrôlée ne change qu’avec l’accord explicite, puis la structure est à vérifier', function (string $url, string $locale) {
    $send = fn (array $data) => $this->from($url)->put($url.'/'.$this->organization->uuid.'/informations', ($this->identity)($data))->assertRedirect($url);
    $accepted = ['reverification_accepted' => '1'];

    $send(['legal_name' => 'Cacao Nouveau']);
    $this->get($url)->assertSee(__('portail.organization.identity.accept_error', locale: $locale))->assertSee('value="Cacao Nouveau"', false)->assertSee('<details open="open" class="more">', false);
    expect($this->organization->fresh()->legal_name)->toBe('Cacao Export');

    $send($accepted)->assertSessionHas('info', __('portail.organization.flash.identity_unchanged', locale: $locale));
    $send([...$accepted, 'legal_name' => 'Cacao Nouveau'])->assertSessionHas('success', __('portail.organization.flash.identity', locale: $locale));
    expect($this->organization->fresh())->legal_name->toBe('Cacao Nouveau')->verification_status->toBe(VerificationStatus::Pending);

    $send([...$accepted, 'legal_name' => 'Encore'])->assertSessionHas('error');
})->with('langues de la structure');

test('une structure refusée se corrige et se renvoie', function () {
    ($this->status)(VerificationStatus::Rejected, 'RCCM illisible');
    Organization::factory()->create(['ncc' => 'PRIS-1']);

    $this->from(STRUCTURE)->post($this->url.'/renvoi', ($this->identity)(['ncc' => 'pris-1']))->assertRedirect(STRUCTURE);
    $this->get(STRUCTURE)->assertSee('id="f-ncc-erreur"', false)->assertSee('value="pris-1"', false);

    $this->post($this->url.'/renvoi', ($this->identity)(['rccm' => 'CORRIGE-1']))->assertRedirect(STRUCTURE)->assertSessionHas('success', __('portail.organization.flash.resubmitted'));
    expect($this->organization->fresh())->rccm->toBe('CORRIGE-1')->rejection_reason->toBeNull()->verification_status->toBe(VerificationStatus::Pending);
});

test('les avis de l’espace mènent à la bonne section', function (OrganizationRole $role, VerificationStatus $status, string $section) {
    ($this->as)($role);
    ($this->status)($status);

    foreach (['', '/bsc'] as $path) {
        $this->get('http://localhost/espace'.$path)->assertSee('href="'.STRUCTURE.'#'.$section.'"', false);
        $this->get('http://localhost/en/espace'.$path)->assertSee('href="'.STRUCTURE_EN.'#'.$section.'"', false);
    }
    $this->get(STRUCTURE)->assertSee('id="'.$section.'"', false);
})->with([
    [OrganizationRole::Owner, VerificationStatus::Rejected, 'informations'],
    [OrganizationRole::Manager, VerificationStatus::Pending, 'pieces'],
    [OrganizationRole::Agent, VerificationStatus::Rejected, 'statut'],
    [OrganizationRole::Agent, VerificationStatus::Pending, 'statut'],
    [OrganizationRole::Owner, VerificationStatus::Suspended, 'statut'],
]);

test('une pièce s’ajoute, se remplace et se retire, sauf si l’OIC l’a acceptée', function () {
    $accepted = ($this->document)(ReviewStatus::Accepted);

    $this->post($this->url.'/pieces', ['kind' => 'rccm', 'file' => ($this->pdf)()])->assertRedirect(STRUCTURE)->assertSessionHas('success');
    $added = $this->organization->documents()->where('original_name', 'rccm.pdf')->sole();
    expect($added->kind)->toBe(OrganizationDocumentKind::Rccm);

    $html = $this->get(STRUCTURE)->assertSee('[à fournir]')->assertSee(__('portail.organization.documents.locked'))->getContent();
    expect(substr_count($html, '/remplacement"'))->toBe(1);

    $this->post($this->url."/pieces/{$added->uuid}/remplacement", ['file' => ($this->pdf)('rccm-2.pdf')])->assertRedirect(STRUCTURE)->assertSessionHas('success');
    $replaced = $this->organization->documents()->where('original_name', 'rccm-2.pdf')->sole();
    expect($added->fresh()->trashed())->toBeTrue();

    $this->delete($this->url."/pieces/{$replaced->uuid}")->assertRedirect(STRUCTURE)->assertSessionHas('success');
    $this->from(STRUCTURE)->delete($this->url."/pieces/{$accepted->uuid}")->assertRedirect(STRUCTURE)->assertSessionHas('error', __('domain.organization_document_locked'));
    expect($this->organization->documents()->pluck('id')->all())->toBe([$accepted->id]);
});

test('une pièce refusée montre son motif, et une erreur de fichier reste sur la bonne pièce', function () {
    $rejected = ($this->document)(ReviewStatus::Rejected);
    ($this->document)();

    $this->from(STRUCTURE)->post($this->url."/pieces/{$rejected->uuid}/remplacement", ['file' => UploadedFile::fake()->createWithContent('faux.pdf', 'texte')])->assertRedirect(STRUCTURE);
    $html = $this->get(STRUCTURE)->assertSee('Copie <floue>')->assertSee('id="f-file-'.$rejected->uuid.'-erreur"', false)->getContent();
    expect(substr_count($html, 'class="ep-err" id='))->toBe(1)->and(substr_count($html, '<details open="open"'))->toBe(1);

    $this->from(STRUCTURE)->post($this->url.'/pieces', ['kind' => 'rccm'])->assertRedirect(STRUCTURE);
    $this->get(STRUCTURE)->assertSee('id="f-file-erreur"', false)->assertSee(__('portail.bsc.errors.file_required'));
});

test('un envoi plus lourd que la limite de PHP revient au bon champ', function (string $url) {
    $document = ($this->document)();
    $send = fn (string $path) => $this->call('POST', "{$url}/{$this->organization->uuid}/{$path}", server: ['CONTENT_LENGTH' => 900 * 1024 * 1024]);

    $send('pieces')->assertRedirect($url.'?fichier=trop-lourd');
    $this->get($url.'?fichier=trop-lourd')->assertOk()->assertSee('id="f-file-erreur"', false);
    $send("pieces/{$document->uuid}/remplacement")->assertRedirect($back = "{$url}?fichier=trop-lourd&piece={$document->uuid}");
    $this->get($back)->assertOk()->assertSee('id="f-file-'.$document->uuid.'-erreur"', false)->assertDontSee('id="f-file-erreur"', false);
    $this->get($url.'?fichier=trop-lourd&piece[]=x')->assertOk();
    $send('invitations')->assertStatus(413);
})->with('langues de la structure');

test('le téléchargement demande une adresse signée, encore valable, et le droit de voir la pièce', function (string $url) {
    ($this->document)(data: ['original_name' => 'ncc.pdf']);
    preg_match('~href="('.preg_quote("{$url}/{$this->organization->uuid}/pieces/", '~').'[^"]+)"~', $this->get($url)->getContent(), $found);
    $link = html_entity_decode($found[1]);

    $this->get($link)->assertOk()->assertDownload('ncc.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(Str::before($link, '?'))->assertRedirect($url)->assertSessionHas('error');
    ($this->as)(OrganizationRole::Agent);
    $this->get($link)->assertForbidden();
    $this->actingAs(User::factory()->inOrganization()->create())->get($link)->assertNotFound();
    $this->travel(16)->minutes();
    $this->actingAs($this->owner)->get($link)->assertRedirect($url)->assertSessionHas('error');
})->with('langues de la structure');

test('un titulaire invite, renvoie et annule, sans apprendre si l’adresse a un compte', function (string $url, string $locale) {
    User::factory()->create(['email' => 'connue@example.com']);
    $base = "{$url}/{$this->organization->uuid}/invitations";
    $invite = fn (string $email) => $this->from($url)->post($base, ['formulaire' => 'invitation', 'email' => $email, 'role' => 'agent'])->assertRedirect($url);
    $messages = [];

    foreach (['connue@example.com', 'nouvelle@example.com'] as $email) {
        $invite($email);
        $messages[] = str_replace($email, 'X', session('success'));
    }
    expect($messages[0])->toBe($messages[1])->toContain('X');
    Notification::assertSentTo(new AnonymousNotifiable, MemberInvited::class);

    $invite('connue@example.com')->assertSessionHas('error', __('domain.organization_invitation_exists', locale: $locale));
    $invite('incomplete');
    $html = $this->get($url)->assertSee('connue@example.com')->assertSee('id="f-invite-email-erreur"', false)->assertDontSee('id="f-email-erreur"', false)->getContent();
    expect(substr_count($html, 'value="incomplete"'))->toBe(1);

    $invitation = $this->organization->invitations()->where('email', 'connue@example.com')->sole();
    $this->travel(8)->days();
    $this->get($url)->assertSee(__('enums.organization_invitation_status.expired', locale: $locale));
    $this->post("{$base}/{$invitation->uuid}/renvoi")->assertRedirect($url)->assertSessionHas('success');
    expect($invitation->fresh()->expires_at->isFuture())->toBeTrue()->and($invitation->fresh()->token_hash)->not->toBe($invitation->token_hash);
    $this->delete("{$base}/{$invitation->uuid}")->assertRedirect($url)->assertSessionHas('success');
    $this->get($url); // le message affiché une fois cite l'adresse
    $this->get($url)->assertDontSee('connue@example.com');
})->with('langues de la structure');

test('un titulaire change un rôle et retire un membre, jamais le dernier titulaire', function () {
    $member = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create(['name' => 'Yao Membre']);
    $me = $this->url.'/membres/'.$this->owner->uuid;
    $other = $this->url.'/membres/'.$member->uuid;

    $this->get(STRUCTURE)->assertSee('Yao Membre')->assertSee(__('portail.organization.members.last_owner'))->assertSee(__('portail.organization.leave.last_owner'))
        ->assertSee($other, false)->assertDontSee($me, false)->assertDontSee('/depart', false);
    $this->from(STRUCTURE)->put($me, ['role' => 'agent'])->assertSessionHas('error', __('domain.organization_last_owner'));
    $this->from(STRUCTURE)->post($this->url.'/depart')->assertRedirect(STRUCTURE)->assertSessionHas('error', __('domain.organization_last_owner'));
    $this->from(STRUCTURE)->put($other, ['role' => 'chef'])->assertRedirect(STRUCTURE)->assertSessionHasErrors('role');

    $this->put($other, ['role' => 'owner'])->assertRedirect(STRUCTURE)->assertSessionHas('success');
    $this->get(STRUCTURE)->assertSee($me, false)->assertSee('/depart', false);
    $this->delete($other)->assertRedirect(STRUCTURE)->assertSessionHas('success');
    $this->assertAuthenticatedAs($this->owner);
    expect($this->organization->members()->pluck('name')->all())->toBe(['Awa Titulaire']);
});

test('quitter sa seule structure termine la session', function (string $url, string $locale) {
    config(['session.driver' => 'database']);
    $member = ($this->as)(OrganizationRole::Agent);
    DB::table('sessions')->insert(['id' => 'telephone', 'user_id' => $member->id, 'payload' => '', 'last_activity' => time()]);

    $this->get($url)->assertSee(__('portail.organization.leave.text_last', locale: $locale));
    $this->post("{$url}/{$this->organization->uuid}/depart")->assertRedirect(str_replace('/espace/structure', '/connexion', $url))
        ->assertSessionHas('success', __('portail.organization.flash.left_last', ['organization' => 'Cacao Export'], $locale));

    $this->assertGuest();
    expect(DB::table('sessions')->where('user_id', $member->id)->count())->toBe(0)->and($this->organization->members()->count())->toBe(1);
})->with('langues de la structure');

test('avec une autre structure, la session continue et une page restée ouverte ne quitte pas la suivante', function () {
    $member = ($this->as)(OrganizationRole::Agent);
    $second = Organization::factory()->verified()->create(['legal_name' => 'Seconde SA']);
    $second->members()->attach($member, ['role' => OrganizationRole::Agent, 'accepted_at' => now()]);

    $this->post($this->url.'/depart')->assertRedirect('http://localhost/espace')
        ->assertSessionHas('success', __('portail.organization.flash.left', ['organization' => 'Cacao Export', 'current' => 'Seconde SA']));
    $this->assertAuthenticatedAs($member);
    $this->post($this->url.'/depart')->assertNotFound();
    $this->get('http://localhost/espace');
    $this->get(STRUCTURE)->assertOk()->assertSee('Seconde SA')->assertDontSee('Cacao Export');
    expect($second->members()->count())->toBe(1);
});
