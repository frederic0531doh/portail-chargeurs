<?php

use App\Http\Controllers\Admin\AttachmentController;
use App\Http\Controllers\Admin\Auth\ConfirmPasswordController;
use App\Http\Controllers\Admin\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Admin\Auth\TwoFactorSetupController;
use App\Http\Controllers\Admin\ComponentDemoController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\InboxController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Middleware\Admin\EnsureTwoFactorConfirmed;
use App\Http\Middleware\Admin\ReturnToAgentAfterPassword;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;

/*
| Administration (docs/portail/admin.md), chargée avec le groupe `web`. Chaque module ajoute ses routes dans le
| dernier groupe, sous `can:admin.<module>` ; sa page d'accueil se nomme `admin.<module>.index`.
*/

// Pages attendues par Fortify, communes à tous les comptes.
Route::get('/double-authentification', TwoFactorChallengeController::class)->middleware('guest')->name('two-factor.login');
Route::get('/confirmer-mot-de-passe', ConfirmPasswordController::class)->middleware('auth')->name('password.confirm');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::view('/connexion', 'admin.auth.login')->name('login');
        // Contrôleurs de Fortify : le chemin /admin/* n'admet que les agents (FortifyServiceProvider).
        Route::post('/connexion', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login')->name('login.store');
        Route::post('/double-authentification', [TwoFactorAuthenticatedSessionController::class, 'store'])->middleware('throttle:two-factor')->name('two-factor.login.store');
    });

    Route::middleware(['auth', 'staff', 'can:access-admin'])->group(function () {
        Route::get('/double-authentification/activation', TwoFactorSetupController::class)->middleware('password.confirm')->name('two-factor.setup');

        Route::middleware(EnsureTwoFactorConfirmed::class)->group(function () {
            Route::get('/', DashboardController::class)->name('dashboard');
            Route::get('/recherche', SearchController::class)->name('search');
            Route::post('/mes-notifications/lues', [InboxController::class, 'markAllRead'])->name('inbox.read');
            Route::get('/pieces/{type}/{uuid}', [AttachmentController::class, 'show'])
                ->whereIn('type', array_keys(AttachmentController::TYPES))->whereUuid('uuid')
                ->middleware('signed')->name('attachments.show');

            // Agents : consultation et réinitialisation des accès
            Route::prefix('agents')->name('staff.')->middleware('can:admin.staff')->group(function () {
                Route::get('/', [StaffController::class, 'index'])->name('index');
                Route::get('/{agent}', [StaffController::class, 'show'])->whereUuid('agent')->name('show');

                Route::middleware([ReturnToAgentAfterPassword::class, 'password.confirm'])->group(function () {
                    Route::post('/{agent}/mot-de-passe', [StaffController::class, 'sendPasswordReset'])->whereUuid('agent')->name('password-reset');
                    Route::post('/{agent}/double-authentification', [StaffController::class, 'resetTwoFactor'])->whereUuid('agent')->name('two-factor-reset');
                });
            });

            // Démonstration des composants : 404 hors environnement local
            Route::get('/_composants', [ComponentDemoController::class, 'show'])->name('components');
            Route::post('/_composants', [ComponentDemoController::class, 'store'])->name('components.store');
        });
    });
});
