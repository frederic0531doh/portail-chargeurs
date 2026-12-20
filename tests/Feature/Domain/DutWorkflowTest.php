<?php

use App\Actions\Dut\CancelDutDocument;
use App\Actions\Dut\CancelDutOnRequest;
use App\Actions\Dut\CreateDutDraft;
use App\Actions\Dut\GenerateDutPdf;
use App\Actions\Dut\IssueDutDocument;
use App\Actions\Dut\MarkDutDelivered;
use App\Actions\Dut\MarkDutInTransit;
use App\Actions\Dut\RetryDutPdf;
use App\Actions\Dut\UpdateDutDraft;
use App\Enums\BscStatus;
use App\Enums\DutStatus;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Jobs\Dut\GenerateDutPdfJob;
use App\Models\ActivityLog;
use App\Models\BscRequest;
use App\Models\Device;
use App\Models\DutDocument;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Dut\DutStatusUpdated;
use App\Services\Push\PushSender;
use App\Support\Admin\RecordAction;
use App\Support\Dut\DutAbilities;
use App\Support\Dut\DutFields;
use App\Support\Dut\DutVerification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->member = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    $this->officer = User::factory()->staff(StaffRole::DutOfficer)->create();
    $this->run = [
        'update' => fn ($dut, $user) => app(UpdateDutDraft::class)->handle($dut, $user, ['origin' => 'San Pedro']),
        'issue' => fn ($dut, $user) => app(IssueDutDocument::class)->handle($dut, $user),
        'depart' => fn ($dut, $user) => app(MarkDutInTransit::class)->handle($dut, $user),
        'deliver' => fn ($dut, $user) => app(MarkDutDelivered::class)->handle($dut, $user),
        'cancel' => fn ($dut, $user) => app(CancelDutDocument::class)->handle($dut, $user),
        'cancelOnRequest' => fn ($dut, $user) => app(CancelDutOnRequest::class)->handle($dut, $user, 'Demande du chargeur'),
    ];
});

test('parcours complet : brouillon, émission, PDF, départ, arrivée', function () {
    $bsc = bscAt(BscStatus::InReview, $this->organization);
    $dut = app(CreateDutDraft::class)->handle($this->organization, $this->member);
    expect($dut)->status->toBe(DutStatus::Draft)->created_by->toBe($this->member->id)->reference->toStartWith('DUT-')
        ->and($dut->verificationUrl())->toBeNull()->and(DutFields::missing($dut))->toBe(DutFields::REQUIRED);

    // Tel que saisi dans un formulaire web.
    app(UpdateDutDraft::class)->handle($dut, $this->member, dutInput([
        'tractor_plate' => ' 1234 ab  01 ', 'trailer_plate' => '', 'weight_kg' => "28\u{202F}000,5", 'departure_at' => '2026-12-22T06:30', 'bsc_uuid' => strtoupper($bsc->uuid),
        'status' => 'delivered', 'qr_token' => 'x', 'organization_id' => 999,
    ]));
    expect($dut->fresh())->tractor_plate->toBe('1234 AB 01')->trailer_plate->toBeNull()->weight_kg->toBe('28000.50')->bsc_request_id->toBe($bsc->id)
        ->status->toBe(DutStatus::Draft)->qr_token->toBeNull()->organization_id->toBe($this->organization->id)->departure_at->toDateTimeString()->toBe('2026-12-22 06:30:00');

    app(IssueDutDocument::class)->handle($dut, $this->owner);
    expect($dut->fresh())->status->toBe(DutStatus::Issued)->issued_at->not->toBeNull()->qr_token->toHaveLength(40)
        ->and(Storage::disk('private')->get($dut->fresh()->pdf_path))->toStartWith('%PDF-');

    app(MarkDutInTransit::class)->handle($dut, $this->owner);
    app(MarkDutDelivered::class)->handle($dut, null); // suivi du convoi
    expect($dut->fresh())->status->toBe(DutStatus::Delivered)->arrived_at->not->toBeNull()->departure_at->toDateTimeString()->toBe('2026-12-22 06:30:00')
        ->and($dut->statusHistories()->get()->map->only(['to', 'user_id'])->all())->toBe([
            ['to' => 'delivered', 'user_id' => null], ['to' => 'in_transit', 'user_id' => $this->owner->id], ['to' => 'issued', 'user_id' => $this->owner->id],
        ]);

    $logs = ActivityLog::query()->where('subject_type', 'dut_document')->get();
    expect($logs->pluck('action')->all())->toEqualCanonicalizing(['dut_document.created', 'dut_document.updated', 'dut_document.issued', 'dut_document.pdf_generated', 'dut_document.in_transit', 'dut_document.delivered'])
        ->and($logs->toJson())->not->toContain('Chauffeur de test')->not->toContain('1234 AB 01')->not->toContain('PERMIS-TEST');
});

test('chaque action n’est possible que depuis ses statuts de départ', function (string $action, array $from) {
    $user = $action === 'cancelOnRequest' ? $this->officer : $this->owner;

    foreach (DutStatus::cases() as $status) {
        $dut = dutAt($status, $this->organization);
        $run = fn () => ($this->run[$action])($dut, $user);

        if (in_array($status, $from, true)) {
            $run();
            expect([$dut->fresh()->status, $dut->fresh()->origin])->not->toBe([$status, 'Abidjan']);
        } else {
            expect($run)->toThrow($action === 'update' ? ActionRefused::class : InvalidTransition::class)
                ->and($dut->fresh()->status)->toBe($status)->and($dut->statusHistories()->count())->toBe(0)->and($dut->fresh()->origin)->toBe('Abidjan');
        }
    }
})->with([
    ['update', [DutStatus::Draft]],
    ['issue', [DutStatus::Draft]],
    ['depart', [DutStatus::Issued]],
    ['deliver', [DutStatus::InTransit]],
    ['cancel', [DutStatus::Draft, DutStatus::Issued]],
    ['cancelOnRequest', [DutStatus::Issued]],
]);

test('deux actions simultanées : la seconde, partie d’un écran en retard, est refusée', function () {
    $dut = dutAt(DutStatus::Draft, $this->organization);
    [$first, $second] = [DutDocument::query()->find($dut->id), DutDocument::query()->find($dut->id)];
    app(IssueDutDocument::class)->handle($dut, $this->owner);
    $token = $dut->fresh()->qr_token;

    expect(fn () => app(IssueDutDocument::class)->handle($first, $this->owner))->toThrow(InvalidTransition::class)
        ->and(fn () => app(UpdateDutDraft::class)->handle($second, $this->owner, ['tractor_plate' => '9999 ZZ 01']))->toThrow(ActionRefused::class)
        ->and($dut->fresh())->qr_token->toBe($token)->tractor_plate->toBe('1234 AB 01');

    $late = DutDocument::query()->find($dut->id);
    app(MarkDutInTransit::class)->handle($dut, $this->owner);
    expect(fn () => app(CancelDutOnRequest::class)->handle($late, $this->officer, 'Motif'))->toThrow(InvalidTransition::class)
        ->and($dut->fresh())->status->toBe(DutStatus::InTransit)->cancellation_reason->toBeNull();
});

test('le droit est relu après le verrou : rôle, structure et rôle d’agent retirés entre-temps', function () {
    $dut = dutAt(DutStatus::Draft, $this->organization);
    $this->owner->load('organizations');
    $dut->load('organization');
    Organization::query()->whereKey($this->organization->id)->update(['verification_status' => VerificationStatus::Suspended]);
    expect(fn () => app(IssueDutDocument::class)->handle($dut, $this->owner))->toThrow(AuthorizationException::class);

    Organization::query()->whereKey($this->organization->id)->update(['verification_status' => VerificationStatus::Verified]);
    $this->organization->members()->updateExistingPivot($this->owner->id, ['role' => OrganizationRole::Agent->value]);
    expect(fn () => app(IssueDutDocument::class)->handle($dut, $this->owner))->toThrow(AuthorizationException::class);

    $issued = dutAt(DutStatus::Issued, $this->organization);
    $this->officer->load('staffRoles')->staffRoles()->delete();
    expect(fn () => app(CancelDutOnRequest::class)->handle($issued, $this->officer, 'Motif'))->toThrow(AuthorizationException::class)
        ->and($issued->fresh()->status)->toBe(DutStatus::Issued);
});

test('côté chargeur, chaque rôle et chaque état de la structure a ses droits', function () {
    $draft = dutAt(DutStatus::Draft, $this->organization);
    $issued = dutAt(DutStatus::Issued, $this->organization, ['pdf_path' => 'x']);
    $transit = dutAt(DutStatus::InTransit, $this->organization);
    $manager = User::factory()->inOrganization($this->organization, OrganizationRole::Manager)->create();
    $stranger = User::factory()->inOrganization()->create();
    $on = fn (User $user, DutDocument $dut) => array_keys(array_filter(DutAbilities::for($user->fresh(), $dut->fresh())));

    foreach ([$this->owner, $manager] as $user) {
        expect($on($user, $draft))->toBe(['can_edit', 'can_issue', 'can_cancel'])
            ->and($on($user, $issued))->toBe(['can_cancel', 'can_depart', 'can_download_pdf'])->and($on($user, $transit))->toBe(['can_deliver']);
    }

    expect($on($this->member, $draft))->toBe(['can_edit', 'can_cancel'])->and($on($this->member, $issued))->toBe(['can_download_pdf'])
        ->and($on($this->member, $transit))->toBe([])->and($on($stranger, $draft))->toBe([])->and($on($stranger, $issued))->toBe([]);

    foreach (['issue' => $draft, 'depart' => $issued, 'cancel' => $issued, 'deliver' => $transit] as $action => $dut) {
        expect(fn () => ($this->run[$action])($dut, $this->member))->toThrow(AuthorizationException::class);
    }

    foreach (['update', 'issue', 'depart', 'deliver', 'cancel'] as $action) {
        expect(fn () => ($this->run[$action])($draft, $stranger))->toThrow(AuthorizationException::class)
            ->and(fn () => ($this->run[$action])($draft, $this->officer))->toThrow(AuthorizationException::class);
    }

    expect(fn () => app(CreateDutDraft::class)->handle($this->organization, $stranger))->toThrow(AuthorizationException::class);

    // Nouvelle vérification : plus d'émission, mais un camion parti peut arriver.
    $this->organization->forceFill(['verification_status' => VerificationStatus::Pending])->save();
    expect($on($this->owner, $draft))->toBe(['can_edit', 'can_cancel'])->and($on($this->owner, $transit))->toBe(['can_deliver']);

    $this->organization->forceFill(['verification_status' => VerificationStatus::Suspended])->save();
    expect($on($this->owner, $draft))->toBe([])->and($on($this->owner, $transit))->toBe([])->and($on($this->owner, $issued))->toBe(['can_download_pdf'])
        ->and(fn () => app(CreateDutDraft::class)->handle($this->organization->fresh(), $this->owner->fresh()))->toThrow(AuthorizationException::class);
});

test('côté OIC, seuls les gestionnaires DUT et les super administrateurs agissent', function () {
    $dut = dutAt(DutStatus::Issued, $this->organization);

    foreach (StaffRole::cases() as $role) {
        $agent = User::factory()->staff($role)->create();
        $allowed = in_array($role, [StaffRole::DutOfficer, StaffRole::SuperAdmin], true);

        expect(array_map(fn ($ability) => $agent->can($ability, $dut), ['view', 'cancelOnRequest', 'retryPdf']))->toBe(array_fill(0, 3, $allowed), $role->value)
            ->and($agent->can('viewAny', DutDocument::class))->toBe($allowed)
            ->and($agent->can('update', $dut) || $agent->can('issue', $dut) || $agent->can('track', $dut) || $agent->can('cancel', $dut))->toBeFalse();
    }

    foreach ([$this->owner, User::factory()->staff(StaffRole::BscOfficer)->create()] as $user) {
        expect(fn () => app(CancelDutOnRequest::class)->handle($dut, $user, 'x'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(RetryDutPdf::class)->handle($dut, $user))->toThrow(AuthorizationException::class);
    }

    $this->actingAs($this->officer);
    $button = fn (DutStatus $status) => RecordAction::transition('cancel', '', '', dutAt($status, $this->organization), 'cancelOnRequest', DutStatus::Cancelled, reason: true, from: [DutStatus::Issued])->available;
    expect(array_map($button, DutStatus::cases()))->toBe([false, true, false, false, false]);
});

test('annulation par l’OIC : motif obligatoire, lu par le chargeur, absent du journal', function () {
    $dut = dutAt(DutStatus::Issued, $this->organization);
    expect(fn () => app(CancelDutOnRequest::class)->handle($dut, $this->officer, '  '))->toThrow(ValidationException::class)
        ->and($dut->fresh()->status)->toBe(DutStatus::Issued);

    app(CancelDutOnRequest::class)->handle($dut, $this->officer, 'Camion en panne');
    expect($dut->fresh())->status->toBe(DutStatus::Cancelled)->cancellation_reason->toBe('Camion en panne')
        ->and($dut->statusHistories()->sole())->comment->toBe('Camion en panne')->user_id->toBe($this->officer->id)
        ->and(ActivityLog::query()->where('action', 'dut_document.cancelled')->sole()->toJson())->not->toContain('panne');
});

test('l’émission contrôle tout, champ par champ', function () {
    $dut = app(CreateDutDraft::class)->handle($this->organization, $this->owner);

    try {
        app(IssueDutDocument::class)->handle($dut, $this->owner);
        $this->fail('DUT vide émis');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toEqualCanonicalizing(DutFields::REQUIRED);
    }

    expect($dut->fresh())->status->toBe(DutStatus::Draft)->qr_token->toBeNull();
});

test('un champ rempli doit être au bon format, même dans un brouillon', function (array $data, string $field) {
    $dut = dutAt(DutStatus::Draft, $this->organization);

    expect(fn () => app(UpdateDutDraft::class)->handle($dut, $this->owner, $data))
        ->toThrow(fn (ValidationException $e) => expect(array_keys($e->errors()))->toBe([$field]));
    expect(ActivityLog::query()->where('action', 'dut_document.updated')->count())->toBe(0);
})->with([
    [['tractor_plate' => '1234/AB'], 'tractor_plate'],
    [['tractor_plate' => str_repeat('1', 21)], 'tractor_plate'],
    [['tractor_plate' => 'AA 1', 'trailer_plate' => 'aa 1'], 'trailer_plate'],
    [['driver_phone' => 'appelez-moi'], 'driver_phone'],
    [['weight_kg' => -1], 'weight_kg'],
    [['weight_kg' => '28,000'], 'weight_kg'], // ambigu : refusé plutôt que lu 28
    [['departure_at' => '22/12/2026'], 'departure_at'],
    [['departure_at' => '2026-02-31'], 'departure_at'],
    [['departure_at' => '2026-12-22T25:00'], 'departure_at'],
    [['departure_at' => '2099-01-01'], 'departure_at'],
    [['departure_at' => ['2026-12-22']], 'departure_at'],
    [['bsc_uuid' => 'BSC-2026-00001'], 'bsc_uuid'],
]);

test('un départ sans fuseau est à l’heure de l’OIC, sinon il est converti', function (string $value, string $stored) {
    config(['portail.timezone' => 'Asia/Tokyo']); // décalé, pour distinguer les deux
    $dut = app(CreateDutDraft::class)->handle($this->organization, $this->owner, ['departure_at' => $value]);
    expect($dut->fresh()->departure_at->toDateTimeString())->toBe($stored);
})->with([
    ['2026-12-22', '2026-12-21 15:00:00'],
    ['2026-12-22T06:30', '2026-12-21 21:30:00'],
    ['2026-12-22T06:30:00Z', '2026-12-22 06:30:00'],
    ['2026-12-22T06:30:00.000+02:00', '2026-12-22 04:30:00'],
]);

test('le BSC associé est de la même structure, envoyé, ni refusé ni annulé', function () {
    $dut = dutAt(DutStatus::Draft, $this->organization);
    $link = fn (BscRequest $bsc) => fn () => app(UpdateDutDraft::class)->handle($dut, $this->owner, ['bsc_uuid' => $bsc->uuid]);

    foreach (BscStatus::cases() as $status) {
        in_array($status, [BscStatus::Draft, BscStatus::Rejected, BscStatus::Cancelled], true)
            ? expect($link(bscAt($status, $this->organization)))->toThrow(ValidationException::class)
            : expect($link(bscAt($status, $this->organization))()->bsc_request_id)->not->toBeNull();
    }

    expect($link(bscAt(BscStatus::Validated, Organization::factory()->verified()->create())))->toThrow(ValidationException::class);

    // Refusé après la saisie : l'émission le signale.
    $bsc = bscAt(BscStatus::InReview, $this->organization);
    $link($bsc)();
    $bsc->forceFill(['status' => BscStatus::Rejected])->save();
    expect(fn () => app(IssueDutDocument::class)->handle($dut, $this->owner))->toThrow(fn (ValidationException $e) => expect(array_keys($e->errors()))->toBe(['bsc_uuid']));

    app(UpdateDutDraft::class)->handle($dut, $this->owner, ['bsc_uuid' => null]);
    app(IssueDutDocument::class)->handle($dut, $this->owner);
    expect($dut->fresh())->status->toBe(DutStatus::Issued)->bsc_request_id->toBeNull();
});

test('notifications : le créateur à l’émission, les membres actifs si l’OIC annule', function () {
    $english = User::factory()->inOrganization($this->organization)->create(['locale' => 'en']);
    $disabled = User::factory()->inOrganization($this->organization)->create(['is_active' => false]);
    Device::factory()->for($this->member)->create(['push_token' => 'jeton']);
    $titles = fn (User $user) => $user->notifications()->get()->pluck('data.title')->all();
    $dut = dutAt(DutStatus::Draft, $this->organization, ['created_by' => $this->member->id]);

    app(IssueDutDocument::class)->handle($dut, $this->owner);
    expect($titles($this->member))->toBe(['DUT émis'])->and($titles($this->owner))->toBe([])->and($titles($this->officer))->toBe([])
        ->and(app(PushSender::class)->sent[0]['message']->data)->toBe(['type' => 'dut', 'uuid' => $dut->uuid]);

    app(CancelDutOnRequest::class)->handle($dut, $this->officer, 'Motif précis');
    expect($titles($this->owner))->toBe(['DUT annulé'])->and($titles($english))->toBe(['DUT cancelled'])->and($titles($disabled))->toBe([])
        ->and($this->owner->notifications()->sole()->data)->toMatchArray(['type' => 'dut', 'uuid' => $dut->uuid, 'reason' => 'Motif précis']);

    app(CancelDutDocument::class)->handle(dutAt(DutStatus::Issued, $this->organization), $this->owner); // par le chargeur : personne
    expect($titles($this->owner))->toHaveCount(1);

    // Créateur parti de la structure.
    $left = dutAt(DutStatus::Draft, $this->organization, ['created_by' => User::factory()->inOrganization()->create()->id]);
    app(IssueDutDocument::class)->handle($left, $this->owner);
    expect($left->creator->notifications()->count())->toBe(0);

    app()->setLocale('en');
    expect((new DutStatusUpdated($dut->fresh(), DutStatus::Issued))->toMail($english)->render()->toHtml())->toContain('/en/espace/dut/'.$dut->uuid);
});

test('PDF : en file, sans donnée exécutable, relancé s’il a disparu, jamais après une annulation', function () {
    Queue::fake();
    $dut = dutAt(DutStatus::Draft, $this->organization);
    app(IssueDutDocument::class)->handle($dut, $this->owner);
    Queue::assertPushed(GenerateDutPdfJob::class, 1);
    expect($dut->fresh()->pdf_path)->toBeNull();

    $path = app(GenerateDutPdf::class)->handle($dut)->pdf_path;
    Storage::disk('private')->delete($path);
    app(RetryDutPdf::class)->handle($dut, $this->officer);
    Queue::assertPushed(GenerateDutPdfJob::class, 2);

    $html = view('pdf.dut', ['dut' => $dut->fresh()->forceFill(['goods_description' => '<script>x</script>'])->load(['organization', 'bscRequest'])])->render();
    expect($html)->toContain('Modèle provisoire — [à fournir]', $dut->reference, '22/12/2026', '&lt;script&gt;', 'data:image/svg+xml;base64,')->not->toContain('<script>');

    // Annulé avant que la file ne passe.
    $cancelled = dutAt(DutStatus::Cancelled, $this->organization);
    expect(app(GenerateDutPdf::class)->handle($cancelled)->pdf_path)->toBeNull()
        ->and(fn () => app(RetryDutPdf::class)->handle($cancelled, $this->officer))->toThrow(ActionRefused::class);
});

test('vérification publique : validité selon le statut, et aucune donnée du chauffeur', function () {
    foreach ([[DutStatus::Issued, true], [DutStatus::InTransit, true], [DutStatus::Delivered, false], [DutStatus::Cancelled, false]] as [$status, $valid]) {
        $dut = dutAt($status, $this->organization, ['qr_token' => "jeton{$status->value}"]);
        $shown = DutVerification::find("jeton{$status->value}");

        expect($shown)->toHaveKeys(['reference', 'issued_at', 'departure_at', 'carrier_name', 'origin', 'destination'])
            ->and($shown)->toMatchArray(['status' => $status, 'is_valid' => $valid, 'tractor_plate' => '1234 AB 01'])
            ->and(json_encode($shown))->not->toContain('Chauffeur', 'PERMIS', 'Ciment', $this->organization->legal_name, $dut->uuid);
    }

    dutAt(DutStatus::Draft, $this->organization);
    expect(DutVerification::find('inconnu'))->toBeNull()->and(DutVerification::find(''))->toBeNull();
});

test('recherche par immatriculation, avec ou sans espaces', function () {
    $dut = dutAt(DutStatus::Issued, $this->organization);
    dutAt(DutStatus::Issued, $this->organization, ['tractor_plate' => '9999-ZZ-01', 'trailer_plate' => null, 'origin' => 'Man']);
    $found = fn (string $term) => DutDocument::query()->search($term)->pluck('id')->all();

    expect($found('1234ab01'))->toBe([$dut->id])->and($found('5678 CD'))->toBe([$dut->id])->and($found('1234-AB'))->toBe([$dut->id])
        ->and($found('9999 ZZ'))->toHaveCount(1)->and($found('man'))->toHaveCount(1)->and($found($dut->reference))->toBe([$dut->id])->and($found('introuvable'))->toBe([]);
});
