<?php

use App\Actions\Organization\InviteMember;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Http\Middleware\KeepAddressPrivate;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\Organization\MemberInvited;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

const INVITED = 'awa@example.com';

beforeEach(function () {
    $this->withoutVite();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Cacao <Export> SARL']);
    $this->invitation = OrganizationInvitation::factory()->for($this->organization)->withToken('jeton-test')
        ->create(['email' => INVITED, 'role' => OrganizationRole::Manager]);
    $this->member = fn () => $this->organization->members()->where('email', INVITED)->first();
    $this->input = ['name' => 'Awa Traoré', 'phone' => '+225 01 02 03 04 05', 'password' => 'motdepasse2026', 'terms_accepted' => '1'];
});

dataset('langues des invitations', ['fr' => ['http://localhost', 'fr'], 'en' => ['http://localhost/en', 'en']]);

test('une personne sans compte le crée, accepte et entre dans l’espace avec une nouvelle session', function (string $site, string $locale) {
    $url = $site.'/invitation/jeton-test';

    $this->get($url)->assertOk()->assertSee('Cacao <Export> SARL')->assertSee(INVITED)->assertSee(__('enums.organization_role.manager', locale: $locale))
        ->assertSee(__('portail.invitation.register_text', locale: $locale))->assertSee('action="'.$url.'/inscription"', false)->assertSee('[à fournir]');
    expect(($this->member)())->toBeNull(); // ouvrir le lien n'accepte rien

    $session = session()->getId();
    $this->withCookie(config('session.cookie'), $session)->get($url);
    expect(session()->getId())->toBe($session);

    $this->post($url.'/inscription', [...$this->input, 'email' => 'pirate@example.com'])
        ->assertRedirect($site.'/espace')->assertSessionHas('success', __('portail.invitation.flash.registered', ['organization' => 'Cacao <Export> SARL', 'role' => __('enums.organization_role.manager', locale: $locale)], $locale));

    expect(session()->getId())->not->toBe($session)->and(($this->member)())->locale->toBe($locale)->terms_accepted_at->not->toBeNull()
        ->and(User::query()->where('email', 'pirate@example.com')->exists())->toBeFalse();
    $this->assertAuthenticatedAs(($this->member)());
    $this->get($site.'/espace')->assertOk()->assertSee('Cacao <Export> SARL');
    $this->post($url.'/inscription', $this->input)->assertRedirect($site.'/espace'); // formulaire envoyé deux fois
})->with('langues des invitations');

test('les erreurs de création de compte sont sous les champs et l’invitation reste ouverte', function () {
    $url = 'http://localhost/invitation/jeton-test';

    $this->from($url)->post($url.'/inscription', ['name' => 'Awa Traoré', 'phone' => 'x', 'password' => 'court1'])
        ->assertRedirect($url);
    $this->get($url)->assertSee('id="f-phone-erreur"', false)->assertSee('id="f-password-erreur"', false)->assertSee('id="f-terms-erreur"', false)
        ->assertSee('value="Awa Traoré"', false)->assertDontSee('court1');
    $this->assertGuest();
});

test('inconnue, expirée, annulée ou déjà utilisée : la même page et le même message', function (string $site, string $locale) {
    foreach (['expiree' => ['expires_at' => now()->subMinute()], 'annulee' => ['cancelled_at' => now()], 'utilisee' => ['accepted_at' => now()]] as $token => $state) {
        OrganizationInvitation::factory()->withToken($token)->create([...$state, 'email' => INVITED]);
    }
    $page = fn (string $token) => str_replace($token, 'JETON', preg_replace('~<meta name="csrf-token"[^>]+>|name="_token" value="[^"]+"~', '', $this->get("{$site}/invitation/{$token}")->assertOk()->getContent()));
    $unknown = $page('inconnue');

    expect($unknown)->toContain(__('portail.invitation.invalid_title', locale: $locale))->not->toContain(INVITED);
    foreach (['expiree', 'annulee', 'utilisee'] as $token) {
        expect($page($token))->toBe($unknown);
        $this->from("{$site}/invitation/{$token}")->post("{$site}/invitation/{$token}/inscription", $this->input)->assertRedirect("{$site}/invitation/{$token}");
        expect($page($token))->toBe($unknown); // le message n'est pas doublé
    }
    $this->assertGuest();
})->with('langues des invitations');

test('un compte existant se connecte, revient à l’invitation et l’accepte, même sans structure', function (string $site, string $locale) {
    $user = User::factory()->create(['email' => INVITED]);
    $url = $site.'/invitation/jeton-test';

    $this->actingAs($user)->get($site.'/espace')->assertForbidden()->assertSee(__('portail.auth.no_organization_title', locale: $locale))->assertSee(INVITED)->assertSee('/deconnexion"', false)
        ->assertDontSee(__('portail.errors.403.title', locale: $locale));
    auth()->logout();

    $this->get($url)->assertOk()->assertSee(__('portail.invitation.login_text', locale: $locale))->assertSee('href="'.$site.'/connexion"', false)->assertDontSee('name="password"', false);
    $this->from($url)->post($url)->assertRedirect($site.'/connexion');
    $this->from($url)->post($url.'/inscription', $this->input)->assertRedirect($url)->assertSessionHas('error', __('domain.invitation_account_exists', locale: $locale));
    $this->post($site.'/connexion', ['email' => INVITED, 'password' => 'password'])->assertRedirect($url);

    $this->get($url)->assertOk()->assertSee(__('portail.invitation.accept_text', ['email' => INVITED], $locale))->assertSee('<form method="post" action="'.$url.'"', false);
    expect(($this->member)())->toBeNull();
    $this->post($url)->assertRedirect($site.'/espace')->assertSessionHas('success');
    expect(($this->member)()->is($user))->toBeTrue();
    $this->get($site.'/espace')->assertOk()->assertSee('Cacao <Export> SARL');
})->with('langues des invitations');

test('un compte dont l’e-mail n’est pas vérifié le vérifie d’abord, puis revient', function () {
    $user = User::factory()->unverified()->create(['email' => INVITED]);

    $this->actingAs($user)->get('http://localhost/invitation/jeton-test')->assertSee(__('portail.invitation.verify_text'))->assertSessionHas('url.intended', 'http://localhost/invitation/jeton-test');
    $this->post('http://localhost/invitation/jeton-test')->assertSessionHas('error', __('domain.email_unverified'));
    expect(($this->member)())->toBeNull();
});

test('une personne déjà membre d’une structure apprend que son espace ne change pas', function (string $site, string $locale) {
    $first = Organization::factory()->verified()->create(['legal_name' => 'Première SA']);
    $this->actingAs(User::factory()->inOrganization($first)->create(['email' => INVITED]));
    $names = ['organization' => 'Cacao <Export> SARL', 'current' => 'Première SA'];

    $this->get($site.'/invitation/jeton-test')->assertSee(__('portail.invitation.second', $names, $locale));
    $this->post($site.'/invitation/jeton-test')->assertRedirect($site.'/espace')->assertSessionMissing('success')
        ->assertSessionHas('info', __('portail.invitation.flash.joined_other', [...$names, 'role' => __('enums.organization_role.manager', locale: $locale)], $locale));

    expect(($this->member)())->not->toBeNull();
    $this->get($site.'/espace/structure')->assertSee(__('portail.organization.others', ['names' => 'Cacao <Export> SARL', 'current' => 'Première SA'], $locale));
})->with('langues des invitations');

test('connecté avec une autre adresse : explication, puis changement de compte', function (string $site, string $locale) {
    $url = $site.'/invitation/jeton-test';
    $this->actingAs(User::factory()->inOrganization()->create(['email' => 'autre@example.com']));

    $this->get($url)->assertOk()->assertSee(__('portail.invitation.other', ['email' => 'autre@example.com', 'invited' => INVITED], $locale))->assertDontSee('<form method="post" action="'.$url.'"', false);
    $this->post($url)->assertSessionHas('error', __('domain.invitation_wrong_account', locale: $locale));
    expect(($this->member)())->toBeNull();

    $this->post($url.'/autre-compte')->assertRedirect($url);
    $this->assertGuest();
    $this->get($url)->assertSee(__('portail.invitation.register_text', locale: $locale));
})->with('langues des invitations');

test('un agent de l’OIC ne peut pas accepter', function () {
    $agent = confirmedAgent(StaffRole::Support);
    $this->invitation->forceFill(['email' => $agent->email])->save();

    $this->actingAs($agent)->get('http://localhost/invitation/jeton-test')->assertSee('compte de l’OIC')->assertDontSee('Accepter l’invitation');
    $this->post('http://localhost/invitation/jeton-test')->assertSessionHas('error', __('domain.shipper_only'));
});

test('inscriptions fermées : aucun formulaire, et aucun compte créé', function () {
    app()->detectEnvironment(fn () => 'production');
    $url = 'http://localhost/invitation/jeton-test';

    $this->get($url)->assertOk()->assertSee(__('portail.invitation.closed'))->assertDontSee('name="password"', false);
    // Hors de l'environnement de test, le jeton CSRF est exigé.
    $this->withSession(['_token' => 'x'])->post($url.'/inscription', [...$this->input, '_token' => 'x'])->assertRedirect($url);
    expect(User::query()->where('email', INVITED)->exists())->toBeFalse();
});

test('l’adresse reste privée : ni autre site, ni cache, ni ressource externe, même en erreur', function () {
    $check = function ($response) {
        $response->assertHeader('Referrer-Policy', 'same-origin');
        expect($response->headers->get('Cache-Control'))->toContain('no-store')
            ->and($response->getContent())->not->toMatch('~(?:src|href)="(?:https?:)?//(?!localhost)~');
    };
    $url = 'http://localhost/invitation/jeton-test';

    $check($this->get($url)->assertOk());
    $check($this->get('http://localhost/invitation/inconnue')->assertOk());
    foreach (range(1, 8) as $attempt) {
        $this->get($url)->assertOk();
    }
    $check($this->get($url)->assertTooManyRequests()->assertSee('Trop de tentatives'));

    Route::middleware(['web', KeepAddressPrivate::class])->post('/_test/jeton', fn () => throw new TokenMismatchException);
    $check($this->post('http://localhost/_test/jeton')->assertStatus(419));
    // Les autres pages gardent les polices de la maquette.
    expect($this->get('http://localhost/aide')->getContent())->toContain('fonts.googleapis.com');
});

test('les envois sont limités', function () {
    foreach (range(1, 5) as $attempt) {
        $this->post('http://localhost/invitation/inconnue/inscription', $this->input)->assertRedirect();
    }
    $this->post('http://localhost/invitation/inconnue/inscription', $this->input)->assertTooManyRequests();
});

test('le lien de l’e-mail mène à la page, dans sa langue', function () {
    Notification::fake();
    config(['app.url' => 'http://localhost']);
    $owner = User::factory()->inOrganization($this->organization)->create();

    foreach (['fr', 'en'] as $locale) {
        app()->setLocale($locale);
        app(InviteMember::class)->handle($this->organization, $owner, "nouveau-{$locale}@example.com", OrganizationRole::Agent);
        $mail = Notification::sent(new AnonymousNotifiable, MemberInvited::class)->last();

        $this->get($mail->toMail(new AnonymousNotifiable)->actionUrl)->assertOk()->assertSee('<html lang="'.$locale.'">', false)->assertSee("nouveau-{$locale}@example.com");
    }
});
