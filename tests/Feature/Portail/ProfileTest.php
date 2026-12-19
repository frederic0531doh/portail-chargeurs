<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->inOrganization()->create(['name' => 'Awa Traoré', 'email' => 'awa@example.com', 'phone' => '+225 01 02 03 04 05']);
    $this->actingAs($this->user);
});

dataset('langues du profil', ['fr' => ['http://localhost', 'fr'], 'en' => ['http://localhost/en', 'en']]);

test('le profil montre l’e-mail sans le rendre modifiable', function (string $site, string $locale) {
    $this->get($site.'/espace/profil')->assertOk()->assertSee('awa@example.com')->assertSee(__('portail.profile.email_locked', locale: $locale))
        ->assertSee('value="Awa Traoré"', false)->assertDontSee('name="email"', false)->assertSee('href="'.$site.'/espace/structure"', false)
        ->assertDontSee('portail.profile')->assertDontSee(__('portail.app.soon', locale: $locale));
})->with('langues du profil');

test('nom, téléphone et langue se modifient ; l’e-mail transmis est ignoré', function (string $site, string $locale) {
    $page = $site.'/espace/profil';

    $this->from($page)->put($site.'/compte/profil', ['name' => 'Awa Koné', 'phone' => '+225 07 08 09 10 11', 'locale' => 'en', 'email' => 'autre@example.com'])->assertRedirect($page);
    $this->get($page)->assertSee(__('portail.profile.saved', locale: $locale))->assertSee('value="Awa Koné"', false);
    expect($this->user->fresh())->name->toBe('Awa Koné')->phone->toBe('+225 07 08 09 10 11')->locale->toBe('en')->email->toBe('awa@example.com');

    $this->from($page)->put($site.'/compte/profil', ['name' => '', 'phone' => 'abc', 'locale' => 'de'])->assertRedirect($page);
    $this->get($page)->assertSee('id="f-name-erreur"', false)->assertSee('id="f-phone-erreur"', false)->assertSee('id="f-locale-erreur"', false)->assertSee('value="abc"', false);
})->with('langues du profil');

test('le mot de passe se change avec l’actuel, et les erreurs sont sous les champs', function () {
    $page = 'http://localhost/espace/profil';

    $this->from($page)->put('http://localhost/compte/mot-de-passe', ['current_password' => 'faux', 'password' => 'court1', 'password_confirmation' => 'x'])->assertRedirect($page);
    $this->get($page)->assertSee('id="f-current-password-erreur"', false)->assertSee('id="f-password-erreur"', false)->assertDontSee('court1')->assertDontSee('id="f-name-erreur"', false);

    $this->from($page)->put('http://localhost/compte/mot-de-passe', ['current_password' => 'password', 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x'])->assertRedirect($page);
    $this->get($page)->assertOk()->assertSee(__('portail.profile.password_saved'));
    expect(Hash::check('nouveau2026x', $this->user->fresh()->password))->toBeTrue();
});
