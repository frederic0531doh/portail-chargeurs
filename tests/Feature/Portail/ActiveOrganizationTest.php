<?php

use App\Actions\Organization\SwitchOrganization;
use App\Enums\OrganizationRole;
use App\Enums\VerificationStatus;
use App\Models\BscRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const MY_SPACE = 'http://localhost/espace';
const MY_SPACE_EN = 'http://localhost/en/espace';

beforeEach(function () {
    $this->withoutVite();
    $this->first = Organization::factory()->verified()->create(['legal_name' => 'Première <SA>']);
    $this->second = Organization::factory()->verified()->create(['legal_name' => 'Seconde SA']);
    $this->user = User::factory()->inOrganization($this->first)->inOrganization($this->second, OrganizationRole::Agent)->create();
    $this->actingAs($this->user);

    /** Autre onglet ou autre appareil. */
    $this->switchElsewhere = fn (Organization $organization) => $this->actingAs(app(SwitchOrganization::class)->handle(User::query()->find($this->user->id), $organization));
    /** Valeur d'un champ caché du formulaire de création. */
    $this->hidden = function (string $name, string $html) {
        preg_match('~<input type="hidden" name="'.$name.'" value="([^"]*)"~', $html, $found);

        return $found[1] ?? null;
    };
});

dataset('langues de la structure active', ['fr' => [MY_SPACE, 'fr'], 'en' => [MY_SPACE_EN, 'en']]);

test('le menu liste les structures avec le rôle, et l’envoi change celle de tout l’espace', function (string $space, string $locale) {
    $url = $space.'/structure/'.$this->second->uuid.'/activation';

    foreach (['', '/structure'] as $page) {
        $this->get($space.$page)->assertOk()->assertSee(__('portail.organization.switch.title', locale: $locale))->assertSee('Première <SA>')
            ->assertSee(__('enums.organization_role.agent', locale: $locale))->assertSee('<form method="post" action="'.$url.'"', false)
            ->assertDontSee($this->first->uuid.'/activation')->assertDontSee('portail.organization');
    }

    $this->from($space.'/bsc')->post($url)->assertRedirect($space)
        ->assertSessionHas('success', __('portail.organization.flash.switched', ['organization' => 'Seconde SA'], $locale));
    $this->get($space)->assertSee($this->first->uuid.'/activation')->assertDontSee($this->second->uuid.'/activation');
    expect($this->user->fresh()->currentOrganization()->is($this->second))->toBeTrue();
})->with('langues de la structure active');

test('une personne membre d’une seule structure n’a pas de menu', function () {
    $this->actingAs(User::factory()->inOrganization($this->first)->create());

    foreach (['', '/structure'] as $page) {
        $this->get(MY_SPACE.$page)->assertOk()->assertSee('Première <SA>')->assertDontSee('/activation')->assertDontSee(__('portail.organization.switch.title'));
    }
});

test('la structure d’autrui reste introuvable', function () {
    $this->post(MY_SPACE.'/structure/'.Organization::factory()->verified()->create()->uuid.'/activation')->assertNotFound();

    expect($this->user->fresh()->currentOrganization()->is($this->first))->toBeTrue();
});

test('deux onglets : rien n’est créé, la saisie reste et la page rouverte porte la nouvelle structure', function (string $space, string $locale) {
    $page = $space.'/bsc/nouveau';
    $html = $this->get($page)->assertOk()->getContent();
    $form = ['organization' => ($this->hidden)('organization', $html), 'cle' => ($this->hidden)('cle', $html), 'suite' => 'brouillon'];
    expect($form['organization'])->toBe($this->first->uuid);
    ($this->switchElsewhere)($this->second);

    // Saisie en erreur : le changement de structure est dit d'abord.
    $this->from($page)->post($page, [...$form, 'vessel_name' => 'Aurore', 'port_of_loading' => 'inconnu'])->assertRedirect($page)
        ->assertSessionHasNoErrors()->assertSessionHas('error', __('domain.organization_not_active', ['organization' => 'Seconde SA'], $locale));
    expect(BscRequest::query()->count())->toBe(0);

    $reopened = $this->get($page)->assertSee('value="Aurore"', false)->getContent();
    expect(($this->hidden)('organization', $reopened))->toBe($this->second->uuid)->and(($this->hidden)('cle', $reopened))->not->toBe($form['cle']);
})->with('langues de la structure active');

test('après une erreur de saisie, la clé du formulaire est gardée', function () {
    $form = ['organization' => $this->first->uuid, 'cle' => (string) Str::uuid(), 'port_of_loading' => 'inconnu'];

    $this->from(MY_SPACE.'/bsc/nouveau')->post(MY_SPACE.'/bsc/nouveau', $form)->assertRedirect(MY_SPACE.'/bsc/nouveau');

    $html = $this->get(MY_SPACE.'/bsc/nouveau')->assertSee(__('portail.bsc.errors.port'))->getContent();
    expect(($this->hidden)('cle', $html))->toBe($form['cle']);
});

test('sans structure affichée, la création est refusée et expliquée', function (?string $shown) {
    $this->from(MY_SPACE.'/bsc/nouveau')->post(MY_SPACE.'/bsc/nouveau', ['organization' => $shown, 'vessel_name' => 'Aurore'])->assertRedirect(MY_SPACE.'/bsc/nouveau');

    $this->get(MY_SPACE.'/bsc/nouveau')->assertSee(__('portail.organization.shown_missing'))->assertSee('value="Aurore"', false);
    expect(BscRequest::query()->count())->toBe(0);
})->with(['absente' => null, 'illisible' => 'x']);

test('si la nouvelle structure ne peut rien créer, le refus reste affiché sur la liste', function () {
    $this->second->forceFill(['verification_status' => VerificationStatus::Suspended])->save();
    ($this->switchElsewhere)($this->second);

    $this->from(MY_SPACE.'/bsc/nouveau')->followingRedirects()->post(MY_SPACE.'/bsc/nouveau', ['organization' => $this->first->uuid])
        ->assertOk()->assertSee(__('domain.organization_not_active', ['organization' => 'Seconde SA']))->assertSee(__('portail.app.my_documents'));
});

test('un dossier d’une autre de ses structures se consulte et dit à laquelle il appartient', function (string $space, string $locale) {
    $bsc = BscRequest::factory()->for($this->second)->create(['vessel_name' => 'Boréal']);
    $title = __('portail.organization.elsewhere.title', ['organization' => 'Seconde SA'], $locale);

    foreach (['', '/etape/1'] as $page) {
        $this->get("{$space}/bsc/{$bsc->uuid}{$page}")->assertOk()->assertSee('Boréal')->assertSee($title)
            ->assertSee(__('portail.organization.elsewhere.text', ['current' => 'Première <SA>'], $locale));
    }

    ($this->switchElsewhere)($this->second);
    $this->get("{$space}/bsc/{$bsc->uuid}")->assertOk()->assertDontSee($title);
})->with('langues de la structure active');

test('les polices viennent du site, sur toutes les pages', function (string $page) {
    $html = $this->get('http://localhost'.$page)->getContent();

    expect($html)->toContain('<title>')->not->toMatch('~(?:src|href)="(?:https?:)?//(?!localhost)[^"]*(?:font|googleapis|gstatic)~i');
})->with(['/', '/espace', '/invitation/inconnue', '/page-inconnue']);
