<?php

use App\Enums\BscStatus;
use App\Enums\Contracts\Status;
use App\Enums\FieldRequestType;
use App\Enums\StaffRole;
use App\Enums\UserType;
use App\Models\BscRequest;
use App\Models\Convoy;
use App\Models\FieldRequest;
use App\Models\FreightOffer;
use App\Models\Organization;
use App\Models\Parking;
use App\Models\Service;
use App\Models\User;
use App\Support\DisplayDate;
use App\Support\Reference;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ParkingSeeder;
use Database\Seeders\StaffSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

dataset('enums', fn () => array_map(
    fn (string $file) => 'App\\Enums\\'.basename($file, '.php'),
    glob(dirname(__DIR__, 3).'/app/Enums/*.php'),
));

test('chaque enum a un libellé en français et en anglais', function (string $enum) {
    foreach ($enum::cases() as $case) {
        foreach (['fr', 'en'] as $locale) {
            app()->setLocale($locale);
            expect($case->label())->not->toStartWith('enums.');
        }
    }
})->with('enums');

test('chaque statut a une couleur du portail et des transitions cohérentes', function (string $enum) {
    foreach ($enum::cases() as $case) {
        if (! $case instanceof Status) {
            return expect(true)->toBeTrue();
        }

        expect($case->color())->toBeIn(['ok', 'wait', 'info', 'draft']);

        foreach ($enum::cases() as $to) {
            expect($case->canTransitionTo($to))->toBe(in_array($to, $case->transitions(), true));
        }
    }
})->with('enums');

test('les transitions du BSC suivent workflows.md', function () {
    expect(BscStatus::Draft->canTransitionTo(BscStatus::Submitted))->toBeTrue()
        ->and(BscStatus::Draft->canTransitionTo(BscStatus::Validated))->toBeFalse()
        ->and(BscStatus::Submitted->canTransitionTo(BscStatus::Cancelled))->toBeFalse()
        ->and(BscStatus::Incomplete->canTransitionTo(BscStatus::Submitted))->toBeTrue()
        ->and(BscStatus::Validated->transitions())->toBe([]);
});

test('chaque factory crée un modèle relu avec ses casts', function (string $model) {
    $record = $model::factory()->create();
    $fresh = $model::query()->findOrFail($record->getKey());

    expect($fresh->toArray())->toBeArray();

    if (Schema::hasColumn($fresh->getTable(), 'uuid')) {
        expect(Str::isUuid($fresh->uuid))->toBeTrue();
    }
})->with(fn () => array_map(
    fn (string $file) => 'App\\Models\\'.basename($file, 'Factory.php'),
    glob(dirname(__DIR__, 3).'/database/factories/*Factory.php'),
));

test('les références se suivent, par préfixe et par année', function () {
    $this->travelTo('2026-12-19');
    expect(Reference::next('BSC'))->toBe('BSC-2026-00001')
        ->and(Reference::next('BSC'))->toBe('BSC-2026-00002')
        ->and(Reference::next('DUT'))->toBe('DUT-2026-00001')
        ->and(Reference::next('CV'))->toBe('CV-0001');

    Reference::reserve('BSC-2026-04812');
    Reference::reserve('BSC-2026-00010');
    expect(Reference::next('BSC'))->toBe('BSC-2026-04813');

    $this->travelTo('2027-01-01');
    expect(Reference::next('BSC'))->toBe('BSC-2027-00001')->and(Reference::next('CV'))->toBe('CV-0002')
        ->and(fn () => Reference::next('XXX'))->toThrow(InvalidArgumentException::class);
});

test('chaque dossier reçoit la référence de son type', function () {
    $prefix = fn ($model) => Str::before($model->reference, '-');

    expect($prefix(BscRequest::factory()->create()))->toBe('BSC')
        ->and($prefix(FreightOffer::factory()->create()))->toBe('FRET')
        ->and($prefix(Convoy::factory()->create()))->toBe('CV');

    foreach (['PARC' => FieldRequestType::Parking, 'ERD' => FieldRequestType::BondedWarehouse, 'TRS' => FieldRequestType::Transit, 'ESC' => FieldRequestType::Escort] as $expected => $type) {
        expect($prefix(FieldRequest::factory()->create(['type' => $type])))->toBe($expected);
    }
});

test('les dates s’affichent dans la langue et le fuseau de l’OIC', function () {
    config(['portail.timezone' => 'Asia/Tokyo']); // fuseau décalé : Abidjan est à UTC+0
    expect(DisplayDate::format(now()->setDateTime(2026, 12, 16, 20, 0)))->toContain('17')->toContain('2026')
        ->and(DisplayDate::format(null))->toBeNull();
});

test('les seeders ne créent pas de doublon et gardent les modifications', function () {
    config(['portail.admin.email' => 'Admin@example.com', 'portail.admin.password' => 'motdepasse2026', 'portail.demo.password' => null]);
    $run = fn () => $this->seed([CatalogSeeder::class, ParkingSeeder::class, StaffSeeder::class, DemoSeeder::class]);
    $count = fn () => collect(Schema::getTableListing(schemaQualified: false))->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();

    $run();
    Service::query()->where('slug', 'bsc')->update(['title_fr' => 'Modifié']);
    $before = $count();
    $run();

    expect($count())->toBe($before)->and($before['services'])->toBe(12)
        ->and(Service::query()->where('slug', 'bsc')->value('title_fr'))->toBe('Modifié')
        ->and(Parking::query()->whereNotNull('capacity')->count())->toBe(0);

    $admin = User::query()->where('email', 'admin@example.com')->sole();
    expect($admin->type)->toBe(UserType::Staff)->and($admin->hasStaffRole(StaffRole::Finance))->toBeTrue()
        ->and($admin->can('access-admin'))->toBeTrue();
});

test('les données de démonstration sont refusées en production', function () {
    $this->app->detectEnvironment(fn () => 'production');
    (new DemoSeeder)->run();

    expect(User::query()->count())->toBe(0)->and(Organization::query()->count())->toBe(0);
});

test('StaffSeeder ne crée rien sans configuration, ni avec un mot de passe faible', function () {
    config(['portail.admin.email' => null, 'portail.admin.password' => null]);
    (new StaffSeeder)->run();

    config(['portail.admin.email' => 'admin@example.com', 'portail.admin.password' => 'court']);
    (new StaffSeeder)->run();

    $this->app->detectEnvironment(fn () => 'production');
    (new StaffSeeder)->run();

    expect(User::query()->count())->toBe(0);
});

test('les fichiers de langue ont les mêmes clés', function (string $file) {
    $keys = fn (string $locale) => collect(Arr::dot(require lang_path("{$locale}/{$file}.php")))->keys()->sort()->values()->all();

    expect($keys('en'))->toBe($keys('fr'));
})->with(['api', 'auth', 'domain', 'enums', 'notifications', 'pagination', 'passwords']);
