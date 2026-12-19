<?php

use App\Actions\Bsc\DuplicateBscRequest;
use App\Enums\BscStatus;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Models\ActivityLog;
use App\Models\BscRequest;
use App\Models\Organization;
use App\Models\User;
use App\Support\Bsc\BscAbilities;
use App\Support\Bsc\BscFields;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');
    $this->travelTo('2026-12-19 10:00:00');
    $this->organization = Organization::factory()->verified()->create();
    $this->member = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    $this->officer = User::factory()->staff(StaffRole::BscOfficer)->create();
    $this->rejected = fn (array $data = []) => bscAt(BscStatus::Rejected, $this->organization, $data);
    $this->duplicate = fn (BscRequest $bsc, ?User $user = null, ?string $key = null) => app(DuplicateBscRequest::class)->handle($bsc, $user ?? $this->member, $key ?? (string) Str::uuid());
});

test('seules les informations saisies sont reprises, et le dossier refusé ne change pas', function () {
    $bsc = ($this->rejected)([
        'client_uuid' => (string) Str::uuid(), 'voyage_number' => 'V-12', 'shipper_name' => 'Expéditeur', 'consignee_name' => 'Destinataire',
        'rejection_reason' => 'Doublon', 'complement_reason' => 'Facture', 'assigned_to' => $this->officer->id, 'submitted_at' => now(), 'validated_at' => now(),
        'validated_by' => $this->officer->id, 'fee_decision' => 'charged', 'amount_xof' => 5000, 'fee_decided_at' => now(), 'fee_decided_by' => $this->officer->id,
        'guce_status' => 'sent', 'guce_reference' => 'G-1', 'guce_sent_at' => now(), 'pdf_path' => 'bsc/x.pdf',
    ]);
    $before = $bsc->fresh()->getAttributes();
    $this->travel(1)->hours();

    $draft = ($this->duplicate)($bsc)->fresh();

    expect(BscFields::values($draft))->toBe(BscFields::values($bsc))
        ->and($draft->status)->toBe(BscStatus::Draft)->and($draft->created_by)->toBe($this->member->id)
        ->and($draft->organization_id)->toBe($bsc->organization_id)
        ->and($draft->reference)->not->toBe($bsc->reference)->and($draft->client_uuid)->not->toBe($bsc->client_uuid)
        ->and($draft->documents()->count())->toBe(0)->and($draft->payments()->count())->toBe(0)->and($draft->statusHistories()->count())->toBe(0);

    // Toute autre colonne, présente ou future, reste vide.
    $own = ['id', 'uuid', 'client_uuid', 'reference', 'organization_id', 'created_by', 'status', 'created_at', 'updated_at'];
    expect(array_filter(Arr::except($draft->getAttributes(), [...$own, ...BscFields::all()]), fn ($value) => $value !== null))->toBe([]);

    expect($bsc->fresh()->getAttributes())->toBe($before)->and($bsc->documents()->count())->toBe(2);
    $log = ActivityLog::query()->where('action', 'bsc_request.created')->sole();
    expect($log->changes)->toBe(['copied_from' => $bsc->reference])->and($log->subject_id)->toBe($draft->id)->and($log->user_id)->toBe($this->member->id);
});

test('une arrivée prévue passée est à ressaisir ; celle du jour est gardée', function () {
    $past = ($this->duplicate)(($this->rejected)(['eta' => '2026-12-18']));
    $today = ($this->duplicate)(($this->rejected)(['eta' => '2026-12-19']));

    expect($past->eta)->toBeNull()->and(BscFields::missing($past))->toBe(['eta'])
        ->and($today->eta->format('Y-m-d'))->toBe('2026-12-19');
});

test('une valeur devenue invalide est laissée vide, sans bloquer la copie', function () {
    $draft = ($this->duplicate)(($this->rejected)(['currency' => 'ZZZ', 'container_numbers' => ['MSCU 482193-0', 'faux']]));

    expect($draft->fresh())->currency->toBeNull()->container_numbers->toBeNull()->vessel_name->toBe('Navire de test')
        ->and(BscFields::missing($draft))->toBe(['currency']);
});

test('même droit que la création d’un brouillon', function () {
    $bsc = ($this->rejected)();
    $can = fn (User $user) => BscAbilities::for($user->fresh(), $bsc->fresh())['can_duplicate'];
    expect($can($this->member))->toBeTrue();

    foreach ([User::factory()->inOrganization()->create(), $this->officer] as $outsider) {
        expect($can($outsider))->toBeFalse()->and(fn () => ($this->duplicate)($bsc, $outsider))->toThrow(AuthorizationException::class);
    }

    $this->organization->forceFill(['verification_status' => 'suspended'])->save();
    expect($can($this->member))->toBeFalse()->and(fn () => ($this->duplicate)($bsc->fresh(), $this->member->fresh()))->toThrow(AuthorizationException::class)
        ->and(BscRequest::query()->count())->toBe(1);
});

test('l’identifiant du dossier refusé ne peut pas servir à la copie', function () {
    $key = (string) Str::uuid();
    $bsc = ($this->rejected)(['client_uuid' => $key]);

    expect(fn () => ($this->duplicate)($bsc, key: strtoupper($key)))->toThrow(ValidationException::class);
});
