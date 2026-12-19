<?php

use App\Actions\Account\CorrectUnverifiedEmail;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\Account\ResetPasswordLink;
use App\Notifications\Account\VerifyEmailAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

const SITE = 'http://localhost';

beforeEach(function () {
    $this->withoutVite();
    config(['app.url' => SITE]);
    Notification::fake();
    $this->form = [
        'legal_name' => 'Structure Test', 'profile' => 'carrier', 'ncc' => 'ACCES-1', 'rccm' => 'R1', 'name' => 'Awa Test',
        'phone' => '+225 00 00 00 00 00', 'email' => 'awa@example.com', 'password' => 'motdepasse2026', 'terms_accepted' => '1',
    ];
    /** Envoie depuis une page, puis renvoie la page affichée au navigateur. */
    $this->submit = fn (string $page, string $action, array $data) => $this->followingRedirects()->from(SITE.$page)->post(SITE.$action, $data);
    $this->resetUrl = function (User $user, string $locale): string {
        $url = null;
        Notification::assertSentTo($user, ResetPasswordLink::class, function (ResetPasswordLink $notification) use ($user, $locale, &$url) {
            $current = app()->getLocale();
            app()->setLocale($locale);
            $url = $notification->toMail($user)->actionUrl;
            app()->setLocale($current);

            return true;
        });

        return $url;
    };
});

dataset('langues', ['fr' => ['', 'fr'], 'en' => ['/en', 'en']]);

// Connexion

test('la page de connexion reprend la maquette, sans annoncer le numéro de compte', function () {
    $this->get(SITE.'/connexion')->assertOk()
        ->assertSeeInOrder(['Continuer en tant qu’invité', 'Vos documents, vos convois et vos demandes,', 'au même endroit.', 'Bon retour', 'Rester connecté', 'Mot de passe oublié ?', 'Première visite ?', 'Parcourir en invité'])
        ->assertSee('action="'.SITE.'/connexion"', false)->assertSee('href="'.SITE.'/mot-de-passe-oublie"', false)
        ->assertSee('aria-current="page"', false)
        ->assertDontSee('numéro de compte')->assertDontSee('disabled', false);

    $this->get(SITE.'/en/connexion')->assertSee('Welcome back')->assertSee('action="'.SITE.'/en/connexion"', false)->assertDontSee('account number');
});

test('la connexion réussie ouvre l’espace dans la langue de la page', function (string $prefix) {
    $user = User::factory()->inOrganization()->create(['email' => 'a@example.com']);

    $this->post(SITE.$prefix.'/connexion', ['email' => 'a@example.com', 'password' => 'password'])
        ->assertRedirect(SITE.$prefix.'/espace')->assertCookieMissing(auth()->guard('web')->getRecallerName());
    $this->assertAuthenticatedAs($user);
})->with('langues');

test('« Rester connecté » pose le cookie de reconnexion', function () {
    User::factory()->inOrganization()->create(['email' => 'a@example.com']);

    $this->post(SITE.'/connexion', ['email' => 'a@example.com', 'password' => 'password', 'remember' => '1'])
        ->assertCookie(auth()->guard('web')->getRecallerName());
});

test('une connexion refusée donne le même message pour tous, sans réafficher le mot de passe', function (string $prefix, string $locale) {
    User::factory()->inOrganization()->create(['email' => 'actif@example.com']);
    User::factory()->inOrganization()->create(['email' => 'desactive@example.com', 'is_active' => false]);
    confirmedAgent(StaffRole::Support)->update(['email' => 'agent@example.com']);

    foreach (['actif@example.com' => 'secret-faux', 'inconnu@example.com' => 'password', 'desactive@example.com' => 'password', 'agent@example.com' => 'password'] as $email => $password) {
        ($this->submit)("{$prefix}/connexion", "{$prefix}/connexion", ['email' => $email, 'password' => $password, 'remember' => '1'])
            ->assertOk()->assertSee(__('auth.failed', locale: $locale))->assertSee('value="'.$email.'"', false)
            ->assertSee('aria-describedby="f-email-erreur"', false)->assertSee('autofocus', false)->assertSee('checked', false)
            ->assertDontSee('secret-faux');
        $this->assertGuest();
    }
})->with('langues');

test('les champs vides de la connexion sont signalés', function () {
    ($this->submit)('/connexion', '/connexion', [])
        ->assertSee('Le champ e-mail est obligatoire.')->assertSee('Le champ mot de passe est obligatoire.');
});

test('la limite de tentatives est expliquée, avec le délai', function (string $prefix, string $locale) {
    foreach (range(1, config('portail.auth.attempts_per_minute')) as $attempt) {
        $this->post(SITE.$prefix.'/connexion', ['email' => 'x@example.com', 'password' => 'faux']);
    }

    $response = $this->from(SITE.$prefix.'/connexion')->post(SITE.$prefix.'/connexion', ['email' => 'x@example.com', 'password' => 'faux'])
        ->assertTooManyRequests()->assertHeader('Retry-After')
        ->assertSee(__('portail.auth.throttled_title', locale: $locale))
        ->assertSee('href="'.SITE.$prefix.'/connexion"', false);

    expect($response->getContent())->toMatch($locale === 'fr' ? '/Réessayez dans \d+ secondes?\./' : '/Try again in \d+ seconds?\./');
})->with('langues');

test('les pages d’erreur de l’administration restent celles de Laravel', function () {
    foreach (range(1, config('portail.auth.attempts_per_minute')) as $attempt) {
        $this->post('/admin/connexion', ['email' => 'x@example.com', 'password' => 'faux']);
    }
    $this->post('/admin/connexion', ['email' => 'x@example.com', 'password' => 'faux'])
        ->assertTooManyRequests()->assertSee('Too Many Requests')->assertDontSee('class="ac"', false);

    $this->actingAs(User::factory()->inOrganization()->create())->get('/admin')->assertForbidden()->assertDontSee('class="ac"', false);
});

test('un message flash est affiché sur la page de connexion', function (string $key, string $role) {
    $this->withSession([$key => 'Message de test'])->get(SITE.'/connexion')->assertSee('role="'.$role.'">Message de test', false);
})->with([['success', 'status'], ['error', 'alert']]);

// Inscription

test('la page d’inscription présente les profils, la règle du mot de passe et aucun lien mort', function () {
    $html = $this->get(SITE.'/inscription')->assertOk()
        ->assertSeeInOrder(['Votre profil', 'Importateur', 'Exportateur', 'Transitaire / commissionnaire', 'Transporteur routier', 'Consignataire', 'Autre', 'Raison sociale', 'RCCM', 'Créer mon compte'])
        ->assertSee('Votre espace s’ouvre dès que votre e-mail est vérifié. L’OIC vérifie ensuite votre structure, avant l’envoi de votre première demande.')
        ->assertSee('10 caractères au moins, avec des lettres et des chiffres.')->assertSee('[à fournir]')
        ->assertDontSee('password_confirmation')->getContent();

    expect(substr_count($html, 'type="radio"'))->toBe(6)
        ->and($html)->not->toContain(' checked')->not->toContain('href="#"')->not->toContain('href=""');
});

test('les conditions d’utilisation sont liées dès que l’adresse est fournie', function () {
    Setting::put('links', ['terms' => 'https://exemple.test/conditions']);
    $this->get(SITE.'/inscription')->assertSee('href="https://exemple.test/conditions"', false)->assertDontSee('[à fournir]');

    Setting::put('links', ['terms' => '[à fournir]']);
    $this->get(SITE.'/inscription')->assertDontSee('href="[à fournir]"', false)->assertSee('[à fournir]');
});

test('chaque erreur d’inscription est affichée sous son champ et la saisie est conservée', function (string $field, mixed $value, string $message) {
    User::factory()->create(['email' => 'pris@example.com']);
    Organization::factory()->create(['ncc' => 'PRIS-1']);

    $html = ($this->submit)('/inscription', '/inscription', [...$this->form, $field => $value])->assertOk()->assertSee($message)->getContent();
    $id = ['terms_accepted' => 'f-terms', 'legal_name' => 'f-legal-name'][$field] ?? 'f-'.$field;

    expect($html)->toContain("aria-describedby=\"{$id}-erreur\"", "id=\"{$id}-erreur\">{$message}")
        ->and(substr_count($html, 'class="ep-err"'))->toBe(1)
        ->and(preg_match_all('/<[^>]* autofocus/', $html))->toBe(1);
    if ($field !== 'legal_name') {
        expect($html)->toContain('value="Structure Test"');
    }
    // Le profil choisi est conservé ; sans choix valable, aucun n'est coché.
    preg_match_all('/type="radio"[^>]*value="(\w+)"[^>]* checked/', $html, $checked);
    expect($checked[1])->toBe($field === 'profile' ? [] : ['carrier']);
    expect($html)->not->toContain('motdepasse2026');
    $this->assertGuest();
})->with([
    'profil absent' => ['profile', null, 'Le champ profil est obligatoire.'],
    'profil inconnu' => ['profile', 'pirate', 'La valeur choisie pour profil n’est pas valide.'],
    'raison sociale' => ['legal_name', '', 'Le champ raison sociale est obligatoire.'],
    'NCC absent' => ['ncc', '', 'Le champ numéro de compte contribuable (NCC) est obligatoire.'],
    'NCC déjà pris' => ['ncc', 'pris-1', 'Cette valeur est déjà utilisée pour le champ numéro de compte contribuable (NCC).'],
    'RCCM' => ['rccm', '', 'Le champ RCCM est obligatoire.'],
    'représentant' => ['name', '', 'Le champ nom est obligatoire.'],
    'téléphone absent' => ['phone', '', 'Le champ téléphone est obligatoire.'],
    'téléphone invalide' => ['phone', 'abc', 'Le format du champ téléphone n’est pas valide.'],
    'e-mail absent' => ['email', '', 'Le champ e-mail est obligatoire.'],
    'e-mail invalide' => ['email', 'awa', 'Le champ e-mail doit être une adresse e-mail valide.'],
    'e-mail déjà pris' => ['email', 'pris@example.com', 'Cette valeur est déjà utilisée pour le champ e-mail.'],
    'conditions refusées' => ['terms_accepted', null, 'Le champ conditions d’utilisation est obligatoire.'],
]);

test('le mot de passe d’inscription suit la règle annoncée', function (string $password, string $message) {
    ($this->submit)('/inscription', '/inscription', [...$this->form, 'password' => $password])
        ->assertSee('aria-describedby="f-password-aide f-password-erreur"', false)->assertSee($message);
    $this->assertGuest();
})->with([
    'absent' => ['', 'Le champ mot de passe est obligatoire.'],
    'trop court' => ['abc2026', 'Le champ mot de passe doit contenir au moins 10 caractères.'],
    'sans chiffre' => ['motdepasselong', 'Le champ mot de passe doit contenir au moins un chiffre.'],
    'sans lettre' => ['12345678901', 'Le champ mot de passe doit contenir au moins une lettre.'],
]);

test('les erreurs d’inscription sont en anglais sous /en', function () {
    ($this->submit)('/en/inscription', '/en/inscription', [...$this->form, 'legal_name' => ''])
        ->assertSee('<html lang="en">', false)->assertSee(__('validation.required', ['attribute' => __('validation.attributes.legal_name', locale: 'en')], 'en'));
});

test('les inscriptions fermées n’affichent aucun formulaire, mais le message et les coordonnées', function (string $prefix, string $locale) {
    $this->app->detectEnvironment(fn () => 'production');
    $message = __('domain.registration_closed', locale: $locale);

    $this->get(SITE.$prefix.'/inscription')->assertOk()->assertSee($message)->assertSee('href="tel:+2252721259933"', false)->assertSee('info@oic.ci')
        ->assertDontSee('method="post"', false)->assertDontSee('name="legal_name"', false);

    // Formulaire resté ouvert dans un onglet : refus, puis message affiché une seule fois.
    $response = $this->withSession(['_token' => 'jeton'])->followingRedirects()->post(SITE.$prefix.'/inscription', [...$this->form, '_token' => 'jeton'])
        ->assertOk()->assertSee('role="alert">'.$message, false);
    expect(substr_count($response->getContent(), $message))->toBe(1)->and(User::query()->count())->toBe(0);
})->with('langues');

test('inscription, vérification de l’e-mail, puis ouverture de l’espace', function (string $prefix, string $locale) {
    $this->get(SITE.$prefix.'/inscription')->assertOk();
    ($this->submit)("{$prefix}/inscription", "{$prefix}/inscription", $this->form)
        ->assertOk()->assertSee(__('portail.auth.verify_title', locale: $locale))->assertSee('awa@example.com')
        ->assertSee(__('enums.verification_status.pending', locale: $locale))->assertSee(__('portail.auth.verify_organization', locale: $locale))
        ->assertSee('action="'.SITE.$prefix.'/deconnexion"', false);

    $user = User::query()->sole();
    expect($user->currentOrganization()->profile->value)->toBe('carrier');

    $this->flushSession();
    $this->actingAs($user);
    $this->get(SITE.$prefix.'/espace')->assertRedirect(SITE.$prefix.'/verification-email');
    ($this->submit)("{$prefix}/verification-email", "{$prefix}/verification-email/renvoi", [])->assertOk()->assertSee(__('portail.auth.verify_sent', locale: $locale));
    Notification::assertSentToTimes($user, VerifyEmailAddress::class, 2);

    session()->forget('url.intended');
    app()->setLocale($locale);
    $url = (new VerifyEmailAddress(null))->toMail($user)->actionUrl;
    $this->followingRedirects()->get($url)->assertOk()
        ->assertSee(__('portail.auth.verified', locale: $locale))->assertSee(__('portail.auth.organization_pending', locale: $locale))
        ->assertSee('aria-label="'.__('portail.sidebar.label', locale: $locale).'"', false);

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and($user->fresh()->currentOrganization()->verification_status)->toBe(VerificationStatus::Pending);
})->with('langues');

test('un lien de vérification expiré explique comment en obtenir un autre', function (string $prefix, string $locale) {
    $user = User::factory()->unverified()->inOrganization()->create();
    app()->setLocale($locale);
    $url = (new VerifyEmailAddress(null))->toMail($user)->actionUrl;
    $this->travel(61)->minutes();

    $this->actingAs($user)->get($url)->assertForbidden()
        ->assertSee(__('portail.auth.verify_expired_title', locale: $locale))->assertSee('href="'.SITE.$prefix.'/verification-email"', false);
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
})->with('langues');

test('la page de vérification n’est plus affichée une fois l’e-mail vérifié', function () {
    $this->actingAs(User::factory()->inOrganization()->create())->get(SITE.'/en/verification-email')->assertRedirect(SITE.'/en/espace');
    $this->actingAs(confirmedAgent(StaffRole::Support))->get(SITE.'/en/verification-email')->assertRedirect(SITE.'/admin');
});

// Correction de l'adresse, avant sa vérification

test('le formulaire de correction est replié et remplace le renvoi vers l’OIC', function (string $prefix, string $locale) {
    $user = User::factory()->unverified()->inOrganization()->create(['email' => 'faute@example.com']);

    $html = $this->actingAs($user)->get(SITE.$prefix.'/verification-email')->assertOk()
        ->assertSee(__('portail.auth.verify_wrong', locale: $locale))
        ->assertSee('action="'.SITE.$prefix.'/verification-email/adresse"', false)->assertSee('name="_method" value="PUT"', false)
        ->assertSee('value="faute@example.com"', false)->getContent();

    expect($html)->toMatch('/<details class="ep-panel ac-panel ac-fix"\s*>/')
        ->and(__('portail.auth.verify_wrong', locale: $locale))->not->toContain('OIC');
})->with('langues');

test('une correction refusée rouvre le formulaire, garde l’adresse et jamais le mot de passe', function (array $data, string $field, string $prefix, string $locale) {
    $this->actingAs(User::factory()->unverified()->inOrganization()->create(['email' => 'faute@example.com']));

    $html = $this->followingRedirects()->from(SITE.$prefix.'/verification-email')->put(SITE.$prefix.'/verification-email/adresse', $data)
        ->assertOk()->assertSee('<html lang="'.$locale.'">', false)->getContent();

    expect($html)->toMatch('/<details class="ep-panel ac-panel ac-fix"\s+open/')
        ->toContain('id="f-'.str_replace('_', '-', $field).'-erreur"')->toContain('value="'.$data['email'].'"')
        ->not->toContain('secret-faux')
        ->and(preg_match_all('/<[^>]* autofocus/', $html))->toBe(1);
})->with([
    'mot de passe faux' => [['email' => 'juste@example.com', 'current_password' => 'secret-faux'], 'current_password'],
    'adresse invalide' => [['email' => 'juste', 'current_password' => 'password'], 'email'],
])->with('langues');

test('une correction acceptée est confirmée et affiche la nouvelle adresse', function (string $prefix, string $locale) {
    $user = User::factory()->unverified()->inOrganization()->create(['email' => 'faute@example.com']);

    $this->actingAs($user)->put(SITE.$prefix.'/verification-email/adresse', ['email' => 'juste@example.com', 'current_password' => 'password'])
        ->assertRedirect(SITE.$prefix.'/verification-email');
    $html = $this->actingAs($user->fresh())->get(SITE.$prefix.'/verification-email')->assertOk()
        ->assertSee('role="status">'.e(__('domain.email_corrected', locale: $locale)), false)->assertSee('juste@example.com')->getContent();

    expect($html)->toMatch('/<details class="ep-panel ac-panel ac-fix"\s*>/')->not->toContain('faute@example.com');
})->with('langues');

test('trop de corrections : le motif est affiché et le formulaire reste ouvert', function () {
    $user = User::factory()->unverified()->inOrganization()->create();
    foreach (range(1, 5) as $i) {
        app(CorrectUnverifiedEmail::class)->handle($user, "essai{$i}@example.com");
    }

    $html = $this->actingAs($user->fresh())->followingRedirects()->put(SITE.'/verification-email/adresse', ['email' => 'juste@example.com', 'current_password' => 'password'])
        ->assertSee('role="alert">'.__('domain.too_many_email_changes'), false)->assertSee('value="juste@example.com"', false)->getContent();
    expect($html)->toMatch('/<details class="ep-panel ac-panel ac-fix"\s+open/');
});

test('un agent ne voit pas le formulaire de correction', function () {
    $this->actingAs(User::factory()->unverified()->staff(StaffRole::Support)->create())->get(SITE.'/verification-email')
        ->assertOk()->assertDontSee('verification-email/adresse');
});

// Mot de passe oublié

test('le mot de passe oublié affiche la même page que le compte existe ou non', function (string $prefix, string $locale) {
    User::factory()->inOrganization()->create(['email' => 'a@example.com']);

    $pages = array_map(function (string $email) use ($prefix, $locale) {
        $html = ($this->submit)("{$prefix}/mot-de-passe-oublie", "{$prefix}/mot-de-passe-oublie", ['email' => $email])
            ->assertOk()->assertSee(__('passwords.sent', locale: $locale))->assertDontSee($email)->getContent();

        return preg_replace('/(name="_token" value="|name="csrf-token" content=")[^"]+/', '$1', $html);
    }, ['a@example.com', 'inconnu@example.com', 'a@example.com']); // le troisième envoi est freiné, sans le dire

    expect($pages[1])->toBe($pages[0])->and($pages[2])->toBe($pages[0]);
})->with('langues');

test('parcours complet du mot de passe oublié', function (bool $staff, string $prefix, string $locale) {
    $user = $staff ? confirmedAgent(StaffRole::Support) : User::factory()->inOrganization()->create();
    $user->forceFill(['locale' => $locale])->save();
    $this->post(SITE.$prefix.'/mot-de-passe-oublie', ['email' => $user->email]);
    $url = ($this->resetUrl)($user, $locale);

    $this->get($url)->assertOk()->assertSee(__('portail.auth.reset_title', locale: $locale))->assertSee('value="'.$user->email.'"', false)
        ->assertSee('action="'.SITE.$prefix.'/reinitialiser-mot-de-passe"', false)
        ->assertHeader('Referrer-Policy', 'same-origin')->assertHeader('Cache-Control', 'no-store, private');

    $data = ['token' => Str::between($url, 'mot-de-passe/', '?'), 'email' => $user->email, 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x'];
    $path = Str::after($url, SITE);

    // Une erreur de saisie ne consomme pas le lien.
    ($this->submit)($path, "{$prefix}/reinitialiser-mot-de-passe", [...$data, 'password_confirmation' => 'autre'])
        ->assertOk()->assertSee(__('portail.auth.reset_title', locale: $locale))->assertSee('id="f-password-erreur"', false)->assertDontSee('nouveau2026x');

    $login = $staff ? '/admin/connexion' : $prefix.'/connexion';
    $this->from($url)->post(SITE.$prefix.'/reinitialiser-mot-de-passe', $data)->assertRedirect(SITE.$login)
        ->assertSessionHas('success', __('passwords.reset', locale: $locale));
    $this->get(SITE.$login)->assertOk()->assertSee(__('passwords.reset', locale: $locale));
    $this->assertGuest();

    $this->post(SITE.$login, ['email' => $user->email, 'password' => 'nouveau2026x'])
        ->assertRedirect($staff ? route('two-factor.login') : SITE.$prefix.'/espace');
})->with(['chargeur' => false, 'agent' => true])->with('langues');

test('un lien expiré, déjà utilisé, remplacé ou inconnu donne la même explication', function (string $case, string $prefix, string $locale) {
    $user = User::factory()->inOrganization()->create(['email' => 'a@example.com']);
    $token = Password::createToken($user);
    $email = 'a@example.com';

    match ($case) {
        'expiré' => $this->travel(61)->minutes(),
        'utilisé' => $this->post('/reinitialiser-mot-de-passe', ['token' => $token, 'email' => $email, 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x'])->assertSessionHasNoErrors(),
        'remplacé' => Password::createToken($user),
        'autre compte' => $email = 'inconnu@example.com',
    };
    $page = "{$prefix}/reinitialiser-mot-de-passe/{$token}?email=".urlencode($email);

    $this->flushSession();
    $this->get(SITE.$page)->assertOk()->assertSee(__('portail.auth.reset_invalid_title', locale: $locale))
        ->assertSee('href="'.SITE.$prefix.'/mot-de-passe-oublie"', false)
        ->assertDontSee('name="password"', false)->assertDontSee($email)->assertHeader('Referrer-Policy', 'same-origin');

    // Page restée ouverte : l'envoi ramène à la même explication.
    ($this->submit)($page, "{$prefix}/reinitialiser-mot-de-passe", ['token' => $token, 'email' => $email, 'password' => 'encore2026xx', 'password_confirmation' => 'encore2026xx'])
        ->assertOk()->assertSee(__('portail.auth.reset_invalid_title', locale: $locale));
})->with(['expiré', 'utilisé', 'remplacé', 'autre compte'])->with('langues');

test('un lien sans adresse, ou avec une adresse mal formée, ne provoque pas d’erreur', function (string $query) {
    $this->get(SITE.'/reinitialiser-mot-de-passe/jeton'.$query)->assertOk()->assertSee('Ce lien n’est plus valable');
})->with(['', '?email=', '?email[]=a@example.com']);

test('l’ouverture répétée d’un lien de réinitialisation est limitée', function () {
    foreach (range(1, 10) as $attempt) {
        $this->get(SITE.'/reinitialiser-mot-de-passe/jeton?email=a@example.com')->assertOk();
    }
    $this->get(SITE.'/reinitialiser-mot-de-passe/jeton?email=a@example.com')->assertTooManyRequests()->assertSee('Trop de tentatives');
});

// Déconnexion et pied de page

test('la déconnexion de l’espace est un envoi POST et garde la langue', function (string $prefix) {
    $this->actingAs(User::factory()->inOrganization()->create());
    $this->get(SITE.$prefix.'/espace')->assertOk()->assertSee('<form method="post" action="'.SITE.$prefix.'/deconnexion"', false);

    $this->post(SITE.$prefix.'/deconnexion')->assertRedirect(SITE.$prefix);
    $this->assertGuest();
})->with('langues');

test('l’espace signale une structure en attente, et seulement dans ce cas', function () {
    $user = User::factory()->inOrganization()->create();
    $message = 'Votre structure est en attente de vérification par l’OIC.';

    $user->currentOrganization()->forceFill(['verification_status' => VerificationStatus::Pending])->save();
    $this->actingAs($user->fresh())->get(SITE.'/espace')->assertSee($message);
    $user->currentOrganization()->forceFill(['verification_status' => VerificationStatus::Verified])->save();
    $this->actingAs($user->fresh())->get(SITE.'/espace')->assertDontSee($message);
});

test('le pied de page et l’accueil invitent à contacter l’OIC, sans annoncer de ticket', function () {
    $this->get(SITE.'/')->assertSee('Nous contacter')->assertSee('href="'.SITE.'/aide"', false)->assertDontSee('Créer un ticket');
    $this->get(SITE.'/en')->assertSee('Contact us')->assertSee('href="'.SITE.'/en/aide"', false)->assertDontSee('Create a ticket')->assertDontSee('support ticket');
});
