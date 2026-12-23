<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BscController;
use App\Http\Controllers\Api\V1\BscDocumentController;
use App\Http\Controllers\Api\V1\CheckpointController;
use App\Http\Controllers\Api\V1\ConfigController;
use App\Http\Controllers\Api\V1\ConvoyController;
use App\Http\Controllers\Api\V1\ConvoyTrackingController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\DutController;
use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\Api\V1\FieldRequestController;
use App\Http\Controllers\Api\V1\FreightCapacityController;
use App\Http\Controllers\Api\V1\FreightOfferController;
use App\Http\Controllers\Api\V1\FreightProposalController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MyOrganizationController;
use App\Http\Controllers\Api\V1\ObservatoryController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\OrganizationDocumentController;
use App\Http\Controllers\Api\V1\OrganizationInvitationController;
use App\Http\Controllers\Api\V1\OrganizationMemberController;
use App\Http\Controllers\Api\V1\ParkingController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PaymentWebhookController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\SeminarController;
use App\Http\Controllers\Api\V1\SeminarRegistrationController;
use App\Http\Controllers\Api\V1\ServiceController;
use App\Http\Controllers\Api\V1\ShipperCardController;
use App\Http\Controllers\Api\V1\TelemetryController;
use App\Http\Controllers\Api\V1\TicketController;
use App\Http\Controllers\Api\V1\VehicleController;
use App\Http\Controllers\Api\V1\VerificationController;
use App\Http\Middleware\Api\CheckAppVersion;
use App\Http\Middleware\Api\CheckMaintenance;
use App\Support\Convoy\ConvoyShareLink;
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
    Route::get('/verify/dut/{token}', [VerificationController::class, 'dut'])->whereAlphaNumeric('token')->name('verify.dut');
    Route::get('/verify/card/{token}', [VerificationController::class, 'card'])->whereAlphaNumeric('token')->name('verify.card');
    Route::get('/parkings', [ParkingController::class, 'index'])->name('parkings.index');
    Route::get('/track/{token}', ConvoyTrackingController::class)->where('token', ConvoyShareLink::PATTERN)->name('track');
    // Séminaires et Observatoire : un jeton envoyé, facultatif, calcule les boutons et ouvre les publications réservées.
    Route::get('/seminars', [SeminarController::class, 'index'])->name('seminars.index');
    Route::get('/seminars/{session}', [SeminarController::class, 'show'])->whereUuid('session')->name('seminars.show');
    Route::prefix('observatory')->name('observatory.')->controller(ObservatoryController::class)->group(function () {
        Route::get('/publications', 'publications')->name('publications.index');
        Route::get('/publications/{publication}/download', 'download')->whereUuid('publication')->middleware('signed')->name('publications.download');
        Route::get('/indicators', 'indicators')->name('indicators');
    });

    // Assistance : sans jeton, ticket d'invité ; avec un jeton de chargeur, au nom de la structure active.
    Route::post('/tickets', [TicketController::class, 'store'])->middleware('idempotent')->name('tickets.store');

    // Machines : la signature du prestataire tient lieu d'authentification
    Route::post('/webhooks/payments/{provider}', PaymentWebhookController::class)->whereAlphaNumeric('provider')
        ->withoutMiddleware([CheckMaintenance::class, CheckAppVersion::class])->name('webhooks.payments');

    // Machines : jeton d'un client de télématique (api_clients), limite propre à chaque client
    Route::post('/telemetry/positions', [TelemetryController::class, 'positions'])->middleware(['telemetry', 'throttle:telemetry'])
        ->withoutMiddleware([CheckMaintenance::class, CheckAppVersion::class, 'throttle:api'])->name('telemetry.positions');

    // Accès au compte
    Route::prefix('auth')->name('auth.')->middleware('throttle:auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('idempotent')->name('register');
        Route::post('/login', [AuthController::class, 'login'])->name('login');
        Route::post('/forgot-password', [PasswordResetController::class, 'store'])->name('forgot-password');
        Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('reset-password');
        Route::post('/invitations/preview', [InvitationController::class, 'preview'])->name('invitations.preview');
        Route::post('/invitations/register', [InvitationController::class, 'register'])->middleware('idempotent')->name('invitations.register');
    });

    Route::middleware(['auth:sanctum', 'abilities:shipper'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::put('/auth/email', [EmailVerificationController::class, 'update'])->middleware('throttle:auth')->name('auth.email.update');
        Route::post('/auth/email/verify', [EmailVerificationController::class, 'verify'])->middleware('throttle:auth')->name('auth.email.verify');
        Route::post('/auth/email/resend', [EmailVerificationController::class, 'resend'])->middleware('throttle:auth')->name('auth.email.resend');

        // Hors du groupe `shipper` : la personne invitée peut n'avoir encore aucune structure.
        Route::post('/auth/invitations/accept', [InvitationController::class, 'accept'])->middleware('throttle:auth')->name('auth.invitations.accept');

        Route::get('/me', [MeController::class, 'show'])->name('me.show');
        Route::patch('/me', [MeController::class, 'update'])->name('me.update');
        Route::put('/me/password', [MeController::class, 'password'])->middleware('throttle:auth')->name('me.password');

        // Espace chargeur : e-mail vérifié et structure rattachée. Les modules s'ajoutent ici.
        Route::middleware(['api.verified', 'shipper'])->group(function () {
            Route::post('/devices', [DeviceController::class, 'store'])->name('devices.store');
            Route::delete('/devices', [DeviceController::class, 'destroy'])->name('devices.destroy');

            Route::get('/me/organizations', [MyOrganizationController::class, 'index'])->name('me.organizations');
            Route::put('/me/organization', [MyOrganizationController::class, 'update'])->name('me.organization');

            // `active.organization` : sur chaque adresse dont le résultat dépend de la structure active, sans la nommer.
            Route::get('/dashboard', DashboardController::class)->middleware('active.organization')->name('dashboard');
            Route::get('/search', SearchController::class)->middleware('active.organization')->name('search');

            Route::prefix('organization')->name('organization.')->middleware('active.organization')->group(function () {
                Route::controller(OrganizationController::class)->group(function () {
                    Route::get('/', 'show')->name('show');
                    Route::patch('/', 'update')->name('update');
                    Route::put('/identity', 'identity')->name('identity');
                    Route::post('/resubmit', 'resubmit')->middleware('idempotent')->name('resubmit');
                    Route::post('/leave', 'leave')->name('leave');
                });

                Route::controller(OrganizationDocumentController::class)->prefix('documents')->name('documents.')->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'store')->name('store');
                    Route::prefix('{document}')->whereUuid('document')->middleware('can:view,document')->group(function () {
                        Route::post('/', 'replace')->name('replace');
                        Route::get('/download', 'download')->middleware('signed')->name('download');
                        Route::delete('/', 'destroy')->name('destroy');
                    });
                });

                Route::controller(OrganizationMemberController::class)->prefix('members')->name('members.')->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::patch('/{member}', 'update')->whereUuid('member')->name('update');
                    Route::delete('/{member}', 'destroy')->whereUuid('member')->name('destroy');
                });

                Route::controller(OrganizationInvitationController::class)->prefix('invitations')->name('invitations.')->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'store')->name('store');
                    Route::post('/{invitation}/resend', 'resend')->whereUuid('invitation')->name('resend');
                    Route::delete('/{invitation}', 'destroy')->whereUuid('invitation')->name('destroy');
                });
            });

            Route::controller(BscController::class)->prefix('bsc')->name('bsc.')->group(function () {
                Route::get('/', 'index')->middleware('active.organization')->name('index');
                Route::post('/', 'store')->middleware('active.organization')->name('store');

                Route::prefix('{bsc}')->whereUuid('bsc')->middleware('can:view,bsc')->group(function () {
                    Route::get('/', 'show')->name('show');
                    Route::patch('/', 'update')->name('update');
                    Route::post('/submit', 'submit')->middleware('idempotent')->name('submit');
                    Route::post('/cancel', 'cancel')->name('cancel');
                    Route::post('/duplicate', 'duplicate')->name('duplicate');
                    Route::get('/history', 'history')->name('history');
                    Route::get('/pdf', 'pdf')->name('pdf');
                    Route::get('/pdf/download', 'downloadPdf')->middleware('signed')->name('pdf.download');

                    Route::controller(BscDocumentController::class)->prefix('documents')->name('documents.')->scopeBindings()->group(function () {
                        Route::post('/', 'store')->name('store');
                        Route::get('/{document}/download', 'download')->whereUuid('document')->middleware('signed')->name('download');
                        Route::delete('/{document}', 'destroy')->whereUuid('document')->name('destroy');
                    });
                });
            });

            Route::controller(DutController::class)->prefix('dut')->name('dut.')->group(function () {
                Route::get('/', 'index')->middleware('active.organization')->name('index');
                Route::post('/', 'store')->middleware('active.organization')->name('store');

                Route::prefix('{dut}')->whereUuid('dut')->middleware('can:view,dut')->group(function () {
                    Route::get('/', 'show')->name('show');
                    Route::patch('/', 'update')->name('update');
                    Route::post('/issue', 'issue')->middleware('idempotent')->name('issue');
                    Route::post('/depart', 'depart')->name('depart');
                    Route::post('/deliver', 'deliver')->name('deliver');
                    Route::post('/cancel', 'cancel')->name('cancel');
                    Route::get('/history', 'history')->name('history');
                    Route::get('/pdf', 'pdf')->name('pdf');
                    Route::get('/pdf/download', 'downloadPdf')->middleware('signed')->name('pdf.download');
                });
            });

            Route::get('/checkpoints', [CheckpointController::class, 'index'])->name('checkpoints.index');

            Route::controller(VehicleController::class)->prefix('vehicles')->name('vehicles.')->middleware('active.organization')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
            });

            Route::controller(ConvoyController::class)->prefix('convoys')->name('convoys.')->group(function () {
                Route::get('/', 'index')->middleware('active.organization')->name('index');
                Route::post('/', 'store')->middleware(['active.organization', 'idempotent'])->name('store');

                Route::prefix('{convoy}')->whereUuid('convoy')->middleware('can:view,convoy')->group(function () {
                    Route::get('/', 'show')->name('show');
                    Route::post('/depart', 'depart')->name('depart');
                    Route::post('/arrive', 'arrive')->name('arrive');
                    Route::post('/cancel', 'cancel')->name('cancel');
                    Route::get('/positions', 'positions')->name('positions');
                    Route::post('/share', 'share')->name('share');
                });
            });

            // Bourse de Fret : la proposition et les camions sont publiés au nom de la structure active.
            Route::prefix('freight')->name('freight.')->group(function () {
                Route::controller(FreightOfferController::class)->prefix('offers')->name('offers.')->group(function () {
                    Route::get('/', 'index')->middleware('active.organization')->name('index');
                    Route::get('/mine', 'mine')->middleware('active.organization')->name('mine');
                    Route::post('/', 'store')->middleware('active.organization')->name('store');

                    Route::prefix('{offer}')->whereUuid('offer')->middleware('can:view,offer')->group(function () {
                        Route::get('/', 'show')->name('show');
                        Route::patch('/', 'update')->name('update');
                        Route::post('/publish', 'publish')->middleware('idempotent')->name('publish');
                        Route::post('/cancel', 'cancel')->name('cancel');
                        Route::post('/close', 'close')->name('close');
                        Route::get('/proposals', [FreightProposalController::class, 'index'])->name('proposals.index');
                        Route::post('/proposals', [FreightProposalController::class, 'store'])->middleware(['active.organization', 'idempotent'])->name('proposals.store');
                    });
                });

                Route::controller(FreightProposalController::class)->prefix('proposals')->name('proposals.')->group(function () {
                    Route::get('/', 'mine')->middleware('active.organization')->name('mine');

                    Route::prefix('{proposal}')->whereUuid('proposal')->middleware('can:view,proposal')->group(function () {
                        Route::post('/accept', 'accept')->middleware('idempotent')->name('accept');
                        Route::post('/reject', 'reject')->name('reject');
                        Route::post('/withdraw', 'withdraw')->name('withdraw');
                    });
                });

                Route::controller(FreightCapacityController::class)->prefix('capacities')->name('capacities.')->group(function () {
                    Route::get('/', 'index')->middleware('active.organization')->name('index');
                    Route::get('/mine', 'mine')->middleware('active.organization')->name('mine');
                    Route::post('/', 'store')->middleware(['active.organization', 'idempotent'])->name('store');

                    Route::prefix('{capacity}')->whereUuid('capacity')->middleware('can:view,capacity')->group(function () {
                        Route::get('/', 'show')->name('show');
                        Route::post('/close', 'close')->name('close');
                    });
                });
            });

            Route::controller(FieldRequestController::class)->prefix('field-requests')->name('field-requests.')->group(function () {
                Route::get('/', 'index')->middleware('active.organization')->name('index');
                Route::post('/', 'store')->middleware('active.organization')->name('store');

                Route::prefix('{fieldRequest}')->whereUuid('fieldRequest')->middleware('can:view,fieldRequest')->group(function () {
                    Route::get('/', 'show')->name('show');
                    Route::patch('/', 'update')->name('update');
                    Route::post('/submit', 'submit')->middleware('idempotent')->name('submit');
                    Route::post('/cancel', 'cancel')->name('cancel');
                    Route::get('/history', 'history')->name('history');
                });
            });

            Route::controller(ShipperCardController::class)->prefix('shipper-card')->name('shipper-card.')->group(function () {
                Route::get('/', 'show')->middleware('active.organization')->name('show');
                Route::post('/', 'store')->middleware(['active.organization', 'idempotent'])->name('store');
                Route::post('/renew', 'renew')->middleware(['active.organization', 'idempotent'])->name('renew');
                Route::get('/pdf', 'pdf')->middleware('active.organization')->name('pdf');
                Route::get('/{card}/pdf/download', 'downloadPdf')->whereUuid('card')->middleware(['can:view,card', 'signed'])->name('pdf.download');
            });

            Route::prefix('seminars')->name('seminars.')->group(function () {
                Route::post('/{session}/registrations', [SeminarController::class, 'register'])->whereUuid('session')
                    ->middleware(['can:view,session', 'active.organization', 'idempotent'])->name('registrations.store');

                Route::controller(SeminarRegistrationController::class)->prefix('registrations')->name('registrations.')->group(function () {
                    Route::get('/', 'index')->middleware('active.organization')->name('index');

                    Route::prefix('{registration}')->whereUuid('registration')->middleware('can:view,registration')->group(function () {
                        Route::get('/', 'show')->name('show');
                        Route::delete('/', 'destroy')->name('destroy');
                        Route::get('/certificate', 'certificate')->name('certificate');
                        Route::get('/certificate/download', 'downloadCertificate')->middleware('signed')->name('certificate.download');
                    });
                });
            });

            Route::controller(TicketController::class)->prefix('tickets')->name('tickets.')->group(function () {
                Route::get('/', 'index')->middleware('active.organization')->name('index');

                Route::prefix('{ticket}')->whereUuid('ticket')->middleware('can:view,ticket')->group(function () {
                    Route::get('/', 'show')->name('show');
                    Route::post('/messages', 'reply')->middleware('idempotent')->name('messages.store');
                    Route::post('/close', 'close')->name('close');
                    Route::get('/attachment', 'attachment')->middleware('signed')->name('attachment');
                    Route::get('/messages/{message}/attachment', 'messageAttachment')->whereUuid('message')->middleware('signed')->name('messages.attachment');
                });
            });

            Route::controller(PaymentController::class)->prefix('payments')->name('payments.')->group(function () {
                Route::post('/', 'store')->middleware('idempotent')->name('store');
                Route::prefix('{payment}')->whereUuid('payment')->middleware('can:view,payment')->group(function () {
                    Route::get('/', 'show')->name('show');
                    Route::get('/receipt', 'receipt')->name('receipt');
                    Route::get('/receipt/download', 'downloadReceipt')->middleware('signed')->name('receipt.download');
                });
            });
        });
    });
});
