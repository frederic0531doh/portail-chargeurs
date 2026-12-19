<?php

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    $this->withHeader('Accept-Language', 'fr');
    $this->form = [
        'legal_name' => 'Structure Test', 'profile' => 'importer', 'ncc' => 'COND-1', 'rccm' => 'R1', 'name' => 'Awa Test',
        'phone' => '+225 00 00 00 00 00', 'email' => 'awa@example.com', 'password' => 'motdepasse2026',
    ];
    $this->api = fn (array $terms) => $this->postJson('/api/v1/auth/register', [...$this->form, 'device_name' => 'T', ...$terms], ['Idempotency-Key' => (string) Str::uuid()]);
});

dataset('refus', ['absente' => [[]], 'décochée' => [['terms_accepted' => '0']], 'fausse' => [['terms_accepted' => false]], 'vide' => [['terms_accepted' => '']]]);

test('l’inscription web sans acceptation est refusée', function (array $terms) {
    $this->from('/inscription')->post('/inscription', [...$this->form, ...$terms])
        ->assertRedirect('/inscription')->assertSessionHasErrors('terms_accepted');
    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
})->with('refus');

test('l’inscription par l’API sans acceptation est refusée', function (array $terms) {
    ($this->api)($terms)->assertUnprocessable()->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors('terms_accepted');
    expect(User::query()->count())->toBe(0);
})->with('refus');

test('l’acceptation enregistre la date et la version en vigueur', function (bool $web, ?string $version) {
    $this->freezeSecond();
    if ($version) {
        Setting::put('terms_version', $version);
    }

    $web
        ? $this->post('/inscription', [...$this->form, 'terms_accepted' => 'on', 'terms_version' => 'choisie-par-le-client'])->assertSessionHasNoErrors()
        : ($this->api)(['terms_accepted' => true, 'terms_version' => 'choisie-par-le-client'])->assertCreated();

    $user = User::query()->sole();
    expect($user->terms_accepted_at->equalTo(now()))->toBeTrue()->and($user->terms_version)->toBe($version);
    $this->getJson('/api/v1/config')->assertJsonPath('data.terms_version', $version);
})->with(['web' => true, 'API' => false])->with(['version [à fournir]' => null, 'version fournie' => 'version-de-test']);
