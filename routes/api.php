<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ConfigController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\ServiceController;
use App\Http\Middleware\Api\CheckAppVersion;
use App\Http\Middleware\Api\CheckMaintenance;
use Illuminate\Support\Facades\Route;

/*
| API v1 de l'application mobile (docs/portail/api.md), servie sous /api/v1.
| Aucun changement incompatible dans cette version.
*/
Route::name('api.v1.')->group(function () {
    // Espace invité
    Route::get('/config', ConfigController::class)->withoutMiddleware([CheckMaintenance::class, CheckAppVersion::class])->name('config');
    Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
    Route::get('/services/{slug}', [ServiceController::class, 'show'])->name('services.show');

    // Accès au compte
    Route::prefix('auth')->name('auth.')->middleware('throttle:auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('idempotent')->name('register');
        Route::post('/login', [AuthController::class, 'login'])->name('login');
        Route::post('/forgot-password', [PasswordResetController::class, 'store'])->name('forgot-password');
        Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('reset-password');
    });

    Route::middleware(['auth:sanctum', 'abilities:shipper'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::put('/auth/email', [EmailVerificationController::class, 'update'])->middleware('throttle:auth')->name('auth.email.update');
        Route::post('/auth/email/verify', [EmailVerificationController::class, 'verify'])->middleware('throttle:auth')->name('auth.email.verify');
        Route::post('/auth/email/resend', [EmailVerificationController::class, 'resend'])->middleware('throttle:auth')->name('auth.email.resend');

        Route::get('/me', [MeController::class, 'show'])->name('me.show');
        Route::patch('/me', [MeController::class, 'update'])->name('me.update');
        Route::put('/me/password', [MeController::class, 'password'])->middleware('throttle:auth')->name('me.password');

        // Espace chargeur : e-mail vérifié et structure rattachée. Les modules s'ajoutent ici.
        Route::middleware(['api.verified', 'shipper'])->group(function () {
            Route::post('/devices', [DeviceController::class, 'store'])->name('devices.store');
            Route::delete('/devices', [DeviceController::class, 'destroy'])->name('devices.destroy');
        });
    });
});
