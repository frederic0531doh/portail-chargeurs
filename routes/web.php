<?php

use App\Http\Controllers\Portail\AccessController;
use App\Http\Controllers\Portail\App\BscController;
use App\Http\Controllers\Portail\App\CardController;
use App\Http\Controllers\Portail\App\ConvoyController;
use App\Http\Controllers\Portail\App\DashboardController;
use App\Http\Controllers\Portail\App\DutController;
use App\Http\Controllers\Portail\App\FieldController;
use App\Http\Controllers\Portail\App\FreightController;
use App\Http\Controllers\Portail\ComponentDemoController;
use App\Http\Controllers\Portail\CorrectEmailController;
use App\Http\Controllers\Portail\HelpController;
use App\Http\Controllers\Portail\HomeController;
use App\Http\Controllers\Portail\LocaleController;
use App\Http\Controllers\Portail\ServiceController;
use App\Http\Controllers\Portail\VerificationController;
use Illuminate\Support\Facades\Route;

/*
| Portail web (docs/portail/ecrans.md). Chaque URL existe aussi en anglais sous /en, avec le même
| nom de route : voir App\Http\Middleware\LocalizePortail.
*/

// Espace invité
Route::get('/', HomeController::class)->name('home');
Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
Route::get('/services/{service:slug}', [ServiceController::class, 'show'])->name('services.show');
Route::get('/services/{service:slug}/documents/{document:uuid}', [ServiceController::class, 'document'])->whereUuid('document')->name('services.document');
Route::get('/aide', HelpController::class)->name('help');
Route::get('/verifier/dut/{token}', [VerificationController::class, 'dut'])->name('verify.dut');
Route::get('/verifier/carte/{token}', [VerificationController::class, 'card'])->name('verify.card');
Route::get('/langue/{locale}', LocaleController::class)->whereIn('locale', ['fr', 'en'])->name('locale.switch');

// Accès : pages seulement, les envois sont traités par Fortify (config/fortify.php)
Route::middleware('guest')->group(function () {
    Route::view('/connexion', 'portail.auth.login')->name('login');
    Route::get('/inscription', [AccessController::class, 'register'])->name('register');
    Route::view('/mot-de-passe-oublie', 'portail.auth.forgot-password')->name('password.request');
    Route::get('/reinitialiser-mot-de-passe/{token}', [AccessController::class, 'resetPassword'])->middleware('throttle:10,1')->name('password.reset');
});
Route::get('/verification-email', [AccessController::class, 'verificationNotice'])->middleware('auth')->name('verification.notice');
Route::put('/verification-email/adresse', CorrectEmailController::class)->middleware(['auth', 'shipper', 'throttle:auth'])->name('verification.email.update');

// Espace chargeur : type « shipper » et structure rattachée
Route::middleware(['auth', 'verified', 'shipper'])->prefix('espace')->name('app.')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::controller(BscController::class)->prefix('bsc')->name('bsc.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nouveau', 'create')->name('create');
        Route::get('/{bsc}', 'show')->whereUuid('bsc')->name('show'); // TODO portail-api : {bsc:uuid}
        Route::get('/{bsc}/etape/{step}', 'step')->whereUuid('bsc')->where('step', '[1-5]')->name('step');
    });

    Route::controller(DutController::class)->prefix('dut')->name('dut.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nouveau', 'create')->name('create');
        Route::get('/{dut}', 'show')->whereUuid('dut')->name('show'); // TODO portail-api : {dut:uuid}
    });

    Route::get('/convois', [ConvoyController::class, 'index'])->name('convoys.index');
    Route::get('/convois/{convoy}', [ConvoyController::class, 'show'])->whereUuid('convoy')->name('convoys.show'); // TODO portail-api : {convoy:uuid}
    Route::get('/fret', [FreightController::class, 'index'])->name('freight.index');
    Route::get('/terrain/{type?}', [FieldController::class, 'index'])->whereIn('type', array_keys(FieldController::TYPES))->name('field.index');
    Route::get('/carte', [CardController::class, 'show'])->name('card');
    Route::get('/seminaires', [CardController::class, 'seminars'])->name('seminars.index');

    Route::view('/notifications', 'portail.app.notifications')->name('notifications');
    Route::view('/profil', 'portail.app.profile')->name('profile');
    Route::view('/structure', 'portail.app.organization')->name('organization');
    Route::view('/assistance', 'portail.app.tickets.index')->name('tickets.index');
});

// Démonstration des composants : 404 hors environnement local
Route::get('/_portail/composants', ComponentDemoController::class)->name('portail.components');
