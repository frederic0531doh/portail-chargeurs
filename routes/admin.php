<?php

use App\Http\Controllers\Admin\AttachmentController;
use App\Http\Controllers\Admin\Auth\ConfirmPasswordController;
use App\Http\Controllers\Admin\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Admin\Auth\TwoFactorSetupController;
use App\Http\Controllers\Admin\BscController;
use App\Http\Controllers\Admin\CheckpointController;
use App\Http\Controllers\Admin\ComponentDemoController;
use App\Http\Controllers\Admin\ConvoyAlertController;
use App\Http\Controllers\Admin\ConvoyController;
use App\Http\Controllers\Admin\ConvoyVehicleController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Admin\DutController;
use App\Http\Controllers\Admin\EscortMissionController;
use App\Http\Controllers\Admin\FieldRequestController;
use App\Http\Controllers\Admin\FreightCapacityController;
use App\Http\Controllers\Admin\FreightOfferController;
use App\Http\Controllers\Admin\FreightStatisticsController;
use App\Http\Controllers\Admin\InboxController;
use App\Http\Controllers\Admin\IndicatorController;
use App\Http\Controllers\Admin\NoticeController;
use App\Http\Controllers\Admin\NotificationBroadcastController;
use App\Http\Controllers\Admin\ObservatoryPublicationController;
use App\Http\Controllers\Admin\OrganizationController;
use App\Http\Controllers\Admin\ParkingController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\SeminarRegistrationController;
use App\Http\Controllers\Admin\SeminarSessionController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\ServiceDocumentController;
use App\Http\Controllers\Admin\ServiceFaqController;
use App\Http\Controllers\Admin\ServiceRequirementController;
use App\Http\Controllers\Admin\ServiceStepController;
use App\Http\Controllers\Admin\ShipperCardController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\TelemetryClientController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\WarehouseLotController;
use App\Http\Middleware\Admin\EnsureTwoFactorConfirmed;
use App\Http\Middleware\Admin\ReturnToAgentAfterPassword;
use App\Models\ApiClient;
use App\Models\Convoy;
use App\Models\Document;
use App\Models\DutDocument;
use App\Models\FieldRequest;
use App\Models\FreightCapacity;
use App\Models\FreightOffer;
use App\Models\Indicator;
use App\Models\Notice;
use App\Models\NotificationBroadcast;
use App\Models\ObservatoryPublication;
use App\Models\Payment;
use App\Models\SeminarSession;
use App\Models\Service;
use App\Models\ShipperCard;
use App\Models\Ticket;
use App\Models\Vehicle;
use Illuminate\Auth\Middleware\Authorize;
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

            // Comptes et structures
            Route::prefix('chargeurs')->name('organizations.')->middleware('can:admin.organizations')->group(function () {
                Route::get('/', [OrganizationController::class, 'index'])->name('index');

                Route::prefix('{organization}')->whereUuid('organization')->group(function () {
                    Route::get('/', [OrganizationController::class, 'show'])->name('show');
                    Route::post('/verification', [OrganizationController::class, 'verify'])->name('verify');
                    Route::post('/refus', [OrganizationController::class, 'reject'])->name('reject');
                    Route::post('/suspension', [OrganizationController::class, 'suspend'])->name('suspend');
                    Route::post('/reactivation', [OrganizationController::class, 'reactivate'])->name('reactivate');
                    Route::post('/pieces/{document}/acceptation', [OrganizationController::class, 'acceptDocument'])->whereUuid('document')->name('documents.accept');
                    Route::post('/pieces/{document}/refus', [OrganizationController::class, 'rejectDocument'])->whereUuid('document')->name('documents.reject');
                });
            });

            // Cartes du chargeur : émission (en ligne ou au guichet), refus, renouvellement, clôture d'un renouvellement,
            // suspension, réactivation et PDF (App\Actions\ShipperCard).
            Route::prefix('cartes')->name('cards.')->middleware(['can:admin.cards', Authorize::using('viewAny', ShipperCard::class)])->group(function () {
                Route::get('/', [ShipperCardController::class, 'index'])->name('index');
                Route::post('/guichet', [ShipperCardController::class, 'counter'])->name('counter');

                Route::prefix('{card}')->whereUuid('card')->group(function () {
                    Route::get('/', [ShipperCardController::class, 'show'])->name('show');
                    Route::get('/pdf', [ShipperCardController::class, 'pdf'])->name('pdf');
                    Route::post('/pdf', [ShipperCardController::class, 'regeneratePdf'])->name('pdf.regenerate');
                    Route::post('/emission', [ShipperCardController::class, 'issue'])->name('issue');
                    Route::post('/renouvellement', [ShipperCardController::class, 'renew'])->name('renew');
                    Route::post('/suspension', [ShipperCardController::class, 'suspend'])->name('suspend');
                    Route::post('/reactivation', [ShipperCardController::class, 'reactivate'])->name('reactivate');
                    Route::post('/refus', [ShipperCardController::class, 'refuse'])->name('refuse');
                    Route::post('/cloture-renouvellement', [ShipperCardController::class, 'closeRenewal'])->name('close-renewal');
                });
            });

            // BSC
            Route::prefix('bsc')->name('bsc.')->middleware('can:admin.bsc')->group(function () {
                Route::get('/', [BscController::class, 'index'])->name('index');

                Route::prefix('{bsc}')->whereUuid('bsc')->group(function () {
                    Route::get('/', [BscController::class, 'show'])->name('show');
                    Route::get('/document', [BscController::class, 'document'])->name('document');
                    Route::post('/prise-en-charge', [BscController::class, 'take'])->name('take');
                    Route::post('/attribution', [BscController::class, 'assign'])->name('assign');
                    Route::post('/complement', [BscController::class, 'requestComplement'])->name('complement');
                    Route::post('/refus', [BscController::class, 'reject'])->name('reject');
                    Route::post('/validation', [BscController::class, 'approve'])->name('validate');
                    Route::post('/frais', [BscController::class, 'correctFees'])->name('fees');
                    Route::post('/pdf', [BscController::class, 'retryPdf'])->name('pdf.retry');
                    Route::post('/guce', [BscController::class, 'resendToGuce'])->name('guce.resend');
                    Route::post('/pieces/{document}/acceptation', [BscController::class, 'acceptDocument'])->whereUuid('document')->name('documents.accept');
                    Route::post('/pieces/{document}/refus', [BscController::class, 'rejectDocument'])->whereUuid('document')->name('documents.reject');
                });
            });

            // DUT : consultation, et annulation à la demande du chargeur
            Route::prefix('dut')->name('dut.')->middleware(['can:admin.dut', Authorize::using('viewAny', DutDocument::class)])->group(function () {
                Route::get('/', [DutController::class, 'index'])->name('index');

                Route::prefix('{dut}')->whereUuid('dut')->group(function () {
                    Route::get('/', [DutController::class, 'show'])->name('show');
                    Route::get('/document', [DutController::class, 'document'])->name('document');
                    Route::post('/annulation', [DutController::class, 'cancel'])->name('cancel');
                    Route::post('/pdf', [DutController::class, 'retryPdf'])->name('pdf.retry');
                });
            });

            // Bourse de Fret : offres et camions publiés par les structures, retrait avec motif, statistiques
            Route::prefix('fret')->name('freight.')->middleware('can:admin.freight')->group(function () {
                Route::middleware(Authorize::using('viewAny', FreightOffer::class))->group(function () {
                    Route::get('/', [FreightOfferController::class, 'index'])->name('index');
                    Route::get('/export', [FreightOfferController::class, 'export'])->name('export');
                    Route::get('/statistiques', FreightStatisticsController::class)->name('statistics');
                    Route::get('/{offer}', [FreightOfferController::class, 'show'])->whereUuid('offer')->name('show');
                    Route::post('/{offer}/retrait', [FreightOfferController::class, 'moderate'])->whereUuid('offer')->name('moderate');
                });

                Route::prefix('camions')->name('capacities.')->middleware(Authorize::using('viewAny', FreightCapacity::class))->group(function () {
                    Route::get('/', [FreightCapacityController::class, 'index'])->name('index');
                    Route::get('/export', [FreightCapacityController::class, 'export'])->name('export');
                    Route::get('/{capacity}', [FreightCapacityController::class, 'show'])->whereUuid('capacity')->name('show');
                    Route::post('/{capacity}/retrait', [FreightCapacityController::class, 'moderate'])->whereUuid('capacity')->name('moderate');
                });
            });

            // Convois et géolocalisation : suivi, alertes, véhicules et boîtiers, points de contrôle, télématique
            Route::prefix('convois')->name('convoys.')->middleware('can:admin.convoys')->group(function () {
                Route::middleware(Authorize::using('viewAny', Convoy::class))->group(function () {
                    Route::get('/', [ConvoyController::class, 'index'])->name('index');
                    Route::get('/{convoy}', [ConvoyController::class, 'show'])->whereUuid('convoy')->name('show');
                });

                Route::prefix('alertes')->name('alerts.')->group(function () {
                    Route::get('/', [ConvoyAlertController::class, 'index'])->name('index');
                    Route::post('/acquittement', [ConvoyAlertController::class, 'acknowledgeMany'])->name('acknowledge-many');
                    Route::post('/{alert}/acquittement', [ConvoyAlertController::class, 'acknowledge'])->whereNumber('alert')->name('acknowledge');
                });

                Route::prefix('vehicules')->name('vehicles.')->middleware(Authorize::using('viewAny', Vehicle::class))->group(function () {
                    Route::get('/', [ConvoyVehicleController::class, 'index'])->name('index');
                    Route::post('/{vehicle}/boitier', [ConvoyVehicleController::class, 'assignTracker'])->whereUuid('vehicle')->name('tracker');
                });

                Route::prefix('points-de-controle')->name('checkpoints.')->group(function () {
                    Route::get('/', [CheckpointController::class, 'index'])->name('index');
                    Route::get('/nouveau', [CheckpointController::class, 'create'])->name('create');
                    Route::post('/', [CheckpointController::class, 'store'])->name('store');
                    Route::get('/{checkpoint}/modifier', [CheckpointController::class, 'edit'])->whereUuid('checkpoint')->name('edit');
                    Route::put('/{checkpoint}', [CheckpointController::class, 'update'])->whereUuid('checkpoint')->name('update');
                });

                Route::prefix('telematique')->name('telemetry.')->middleware(Authorize::using('viewAny', ApiClient::class))->group(function () {
                    Route::get('/', [TelemetryClientController::class, 'index'])->name('index');
                    // Mot de passe demandé avant la saisie ; si sa confirmation a expiré à l'envoi, retour à la liste, sans création.
                    Route::middleware('password.confirm')->group(function () {
                        Route::get('/nouveau', [TelemetryClientController::class, 'create'])->name('create');
                        Route::post('/', [TelemetryClientController::class, 'store'])->name('store');
                    });
                    Route::post('/{client}/desactivation', [TelemetryClientController::class, 'deactivate'])->whereNumber('client')->name('deactivate');
                });
            });

            // Services de terrain : une file par service (parcs, entrepôt, transit, escorte), une fiche commune
            Route::prefix('terrain')->middleware(Authorize::using('viewAny', FieldRequest::class))->group(function () {
                Route::prefix('parcs')->name('parking.')->middleware('can:admin.parking')->group(function () {
                    Route::get('/', [FieldRequestController::class, 'index'])->defaults('type', 'parking')->name('index');
                    Route::get('/export', [FieldRequestController::class, 'export'])->defaults('type', 'parking')->name('export');

                    Route::prefix('sites')->name('sites.')->group(function () {
                        Route::get('/', [ParkingController::class, 'index'])->name('index');
                        Route::get('/nouveau', [ParkingController::class, 'create'])->name('create');
                        Route::post('/', [ParkingController::class, 'store'])->name('store');

                        Route::prefix('{parking}')->whereUuid('parking')->group(function () {
                            Route::get('/', [ParkingController::class, 'show'])->name('show');
                            Route::get('/modifier', [ParkingController::class, 'edit'])->name('edit');
                            Route::put('/', [ParkingController::class, 'update'])->name('update');
                            Route::get('/export', [ParkingController::class, 'export'])->name('export');
                            Route::post('/entrees', [ParkingController::class, 'checkIn'])->name('check-in');
                        });
                    });

                    Route::post('/passages/{stay}/sortie', [ParkingController::class, 'checkOut'])->whereUuid('stay')->name('stays.check-out');
                });

                Route::prefix('entrepot')->name('warehouse.')->middleware('can:admin.warehouse')->group(function () {
                    Route::get('/', [FieldRequestController::class, 'index'])->defaults('type', 'bonded_warehouse')->name('index');
                    Route::get('/export', [FieldRequestController::class, 'export'])->defaults('type', 'bonded_warehouse')->name('export');
                    Route::get('/lots', [WarehouseLotController::class, 'index'])->name('lots');
                });

                Route::prefix('transit')->name('transit.')->middleware('can:admin.transit')->group(function () {
                    Route::get('/', [FieldRequestController::class, 'index'])->defaults('type', 'transit')->name('index');
                    Route::get('/export', [FieldRequestController::class, 'export'])->defaults('type', 'transit')->name('export');
                });

                Route::prefix('escorte')->name('escort.')->middleware('can:admin.escort')->group(function () {
                    Route::get('/', [FieldRequestController::class, 'index'])->defaults('type', 'escort')->name('index');
                    Route::get('/export', [FieldRequestController::class, 'export'])->defaults('type', 'escort')->name('export');
                    Route::get('/planning', [EscortMissionController::class, 'planning'])->name('planning');
                });

                // Fiche d'une demande, quel que soit son service (lien de l'e-mail FieldRequestToReview).
                Route::prefix('demandes/{fieldRequest}')->name('field.')->whereUuid('fieldRequest')->group(function () {
                    Route::get('/', [FieldRequestController::class, 'show'])->name('show');
                    Route::post('/prise-en-charge', [FieldRequestController::class, 'take'])->name('take');
                    Route::post('/attribution', [FieldRequestController::class, 'assign'])->name('assign');
                    Route::post('/confirmation', [FieldRequestController::class, 'confirm'])->name('confirm');
                    Route::post('/refus', [FieldRequestController::class, 'reject'])->name('reject');
                    Route::post('/realisation', [FieldRequestController::class, 'complete'])->name('complete');
                    Route::post('/lots', [WarehouseLotController::class, 'store'])->name('lots.store');
                    Route::post('/lots/{lot}/sortie', [WarehouseLotController::class, 'release'])->whereUuid('lot')->name('lots.release');
                    Route::put('/mission', [EscortMissionController::class, 'update'])->name('mission.update');
                    Route::post('/mission/depart', [EscortMissionController::class, 'start'])->name('mission.start');
                    Route::post('/mission/fin', [EscortMissionController::class, 'finish'])->name('mission.finish');
                });
            });

            // Fiches services : les 12 fiches du portail (App\Actions\Service) — textes, ordre, publication, étapes,
            // pièces, questions et documents liés. Aucune fiche ne se crée ni ne se supprime.
            Route::prefix('services')->name('services.')->middleware('can:admin.services')->group(function () {
                Route::get('/', [ServiceController::class, 'index'])->name('index');
                Route::put('/ordre', [ServiceController::class, 'reorder'])->middleware('can:reorder,'.Service::class)->name('reorder');

                Route::prefix('{service}')->scopeBindings()->group(function () {
                    Route::get('/', [ServiceController::class, 'show'])->name('show');

                    Route::middleware('can:update,service')->group(function () {
                        Route::get('/modifier', [ServiceController::class, 'edit'])->name('edit');
                        Route::put('/', [ServiceController::class, 'update'])->name('update');
                        Route::get('/etapes/modifier', [ServiceStepController::class, 'edit'])->name('steps.edit');
                        Route::put('/etapes', [ServiceStepController::class, 'update'])->name('steps.update');
                        Route::get('/pieces/modifier', [ServiceRequirementController::class, 'edit'])->name('requirements.edit');
                        Route::put('/pieces', [ServiceRequirementController::class, 'update'])->name('requirements.update');
                        Route::post('/documents', [ServiceDocumentController::class, 'store'])->name('documents.link');
                        Route::delete('/documents/{document}', [ServiceDocumentController::class, 'destroy'])->whereUuid('document')->name('documents.unlink');
                        Route::get('/questions/nouvelle', [ServiceFaqController::class, 'create'])->name('faqs.create');
                        Route::post('/questions', [ServiceFaqController::class, 'store'])->name('faqs.store');
                        Route::get('/questions/{faq}/modifier', [ServiceFaqController::class, 'edit'])->whereUuid('faq')->name('faqs.edit');
                        Route::put('/questions/{faq}', [ServiceFaqController::class, 'update'])->whereUuid('faq')->name('faqs.update');
                        Route::delete('/questions/{faq}', [ServiceFaqController::class, 'destroy'])->whereUuid('faq')->name('faqs.destroy');
                    });

                    Route::middleware('can:publish,service')->group(function () {
                        Route::post('/publication', [ServiceController::class, 'publish'])->name('publish');
                        Route::post('/depublication', [ServiceController::class, 'unpublish'])->name('unpublish');
                        Route::post('/questions/{faq}/publication', [ServiceFaqController::class, 'publish'])->whereUuid('faq')->name('faqs.publish');
                        Route::post('/questions/{faq}/depublication', [ServiceFaqController::class, 'unpublish'])->whereUuid('faq')->name('faqs.unpublish');
                    });

                    Route::put('/questions/ordre', [ServiceFaqController::class, 'reorder'])->middleware('can:reorder,'.Service::class)->name('faqs.reorder');
                });
            });

            // Avis et informations : avis datés de l'espace invité (App\Actions\Notice), créés non publiés, envoi push unique.
            Route::prefix('avis')->name('notices.')->middleware('can:admin.notices')->group(function () {
                Route::get('/', [NoticeController::class, 'index'])->middleware('can:viewAny,'.Notice::class)->name('index');
                Route::get('/nouveau', [NoticeController::class, 'create'])->middleware('can:create,'.Notice::class)->name('create');
                Route::post('/', [NoticeController::class, 'store'])->middleware('can:create,'.Notice::class)->name('store');

                Route::prefix('{notice}')->whereUuid('notice')->group(function () {
                    Route::get('/', [NoticeController::class, 'show'])->middleware('can:viewAny,'.Notice::class)->name('show');
                    Route::get('/modifier', [NoticeController::class, 'edit'])->middleware('can:update,notice')->name('edit');
                    Route::put('/', [NoticeController::class, 'update'])->middleware('can:update,notice')->name('update');
                    Route::post('/publication', [NoticeController::class, 'publish'])->middleware('can:publish,notice')->name('publish');
                    Route::post('/depublication', [NoticeController::class, 'unpublish'])->middleware('can:publish,notice')->name('unpublish');
                    Route::delete('/', [NoticeController::class, 'destroy'])->middleware('can:delete,notice')->name('destroy');
                    Route::post('/envoi-push', [NoticeController::class, 'sendPush'])->middleware('can:sendPush,notice')->name('push');
                });
            });

            // Documents à télécharger : procédures, guides, formulaires, textes (App\Actions\Document), déposés non publiés.
            Route::prefix('documents')->name('documents.')->middleware('can:admin.documents')->group(function () {
                Route::get('/', [DocumentController::class, 'index'])->middleware('can:viewAny,'.Document::class)->name('index');
                Route::get('/nouveau', [DocumentController::class, 'create'])->middleware('can:create,'.Document::class)->name('create');
                Route::post('/', [DocumentController::class, 'store'])->middleware('can:create,'.Document::class)->name('store');

                Route::prefix('{document}')->whereUuid('document')->group(function () {
                    Route::get('/', [DocumentController::class, 'show'])->middleware('can:viewAny,'.Document::class)->name('show');
                    Route::get('/fichier', [DocumentController::class, 'download'])->middleware('can:viewAny,'.Document::class)->name('download');
                    Route::get('/modifier', [DocumentController::class, 'edit'])->middleware('can:update,document')->name('edit');
                    Route::put('/', [DocumentController::class, 'update'])->middleware('can:update,document')->name('update');
                    Route::put('/fichier', [DocumentController::class, 'replaceFile'])->middleware('can:update,document')->name('file');
                    Route::post('/publication', [DocumentController::class, 'publish'])->middleware('can:publish,document')->name('publish');
                    Route::post('/depublication', [DocumentController::class, 'unpublish'])->middleware('can:publish,document')->name('unpublish');
                    Route::delete('/', [DocumentController::class, 'destroy'])->middleware('can:delete,document')->name('destroy');
                });
            });

            // Séminaires de formation : sessions, inscriptions, présence, attestations et export CSV (App\Actions\Seminar).
            Route::prefix('seminaires')->name('seminars.')->middleware(['can:admin.seminars', Authorize::using('viewAny', SeminarSession::class)])->group(function () {
                Route::get('/', [SeminarSessionController::class, 'index'])->name('index');
                Route::get('/nouvelle', [SeminarSessionController::class, 'create'])->middleware('can:create,'.SeminarSession::class)->name('create');
                Route::post('/', [SeminarSessionController::class, 'store'])->middleware('can:create,'.SeminarSession::class)->name('store');

                Route::prefix('{session}')->whereUuid('session')->group(function () {
                    Route::get('/', [SeminarSessionController::class, 'show'])->name('show');
                    Route::get('/modifier', [SeminarSessionController::class, 'edit'])->middleware('can:update,session')->name('edit');
                    Route::put('/', [SeminarSessionController::class, 'update'])->middleware('can:update,session')->name('update');
                    Route::delete('/', [SeminarSessionController::class, 'destroy'])->middleware('can:delete,session')->name('destroy');
                    Route::post('/publication', [SeminarSessionController::class, 'publish'])->middleware('can:publish,session')->name('publish');
                    Route::post('/depublication', [SeminarSessionController::class, 'unpublish'])->middleware('can:publish,session')->name('unpublish');
                    Route::post('/annulation', [SeminarSessionController::class, 'cancel'])->middleware('can:cancel,session')->name('cancel');
                    Route::post('/presence', [SeminarSessionController::class, 'recordAttendance'])->middleware('can:recordAttendance,session')->name('attendance');
                    Route::get('/export', [SeminarSessionController::class, 'export'])->middleware('can:export,session')->name('export');

                    Route::prefix('inscriptions/{registration}')->name('registrations.')->whereUuid('registration')->scopeBindings()->group(function () {
                        Route::post('/confirmation', [SeminarRegistrationController::class, 'confirm'])->middleware('can:confirm,registration')->name('confirm');
                        Route::post('/refus', [SeminarRegistrationController::class, 'refuse'])->middleware('can:refuse,registration')->name('refuse');
                        Route::post('/attestation', [SeminarRegistrationController::class, 'regenerateCertificate'])->middleware('can:regenerateCertificate,registration')->name('certificate.regenerate');
                        Route::get('/attestation', [SeminarRegistrationController::class, 'certificate'])->name('certificate');
                    });
                });
            });

            // Observatoire des Transports et de la Logistique : publications PDF et indicateurs (App\Actions\Observatory).
            Route::prefix('observatoire')->name('observatory.')->middleware('can:admin.observatory')->group(function () {
                Route::middleware(Authorize::using('viewAny', ObservatoryPublication::class))->group(function () {
                    Route::get('/', [ObservatoryPublicationController::class, 'index'])->name('index');
                    Route::get('/publications/nouvelle', [ObservatoryPublicationController::class, 'create'])->middleware('can:create,'.ObservatoryPublication::class)->name('publications.create');
                    Route::post('/publications', [ObservatoryPublicationController::class, 'store'])->middleware('can:create,'.ObservatoryPublication::class)->name('publications.store');

                    // Publication retirée (`deleted_at`) : rétablie non publiée.
                    Route::post('/publications/{publication}/retablissement', [ObservatoryPublicationController::class, 'restore'])->whereUuid('publication')
                        ->withTrashed()->middleware('can:restore,publication')->name('publications.restore');

                    Route::prefix('publications/{publication}')->name('publications.')->whereUuid('publication')->group(function () {
                        Route::get('/', [ObservatoryPublicationController::class, 'show'])->name('show');
                        Route::get('/fichier', [ObservatoryPublicationController::class, 'download'])->middleware('can:view,publication')->name('download');
                        Route::get('/modifier', [ObservatoryPublicationController::class, 'edit'])->middleware('can:update,publication')->name('edit');
                        Route::put('/', [ObservatoryPublicationController::class, 'update'])->middleware('can:update,publication')->name('update');
                        Route::put('/fichier', [ObservatoryPublicationController::class, 'replaceFile'])->middleware('can:update,publication')->name('file');
                        Route::post('/publication', [ObservatoryPublicationController::class, 'publish'])->middleware('can:publish,publication')->name('publish');
                        Route::post('/depublication', [ObservatoryPublicationController::class, 'unpublish'])->middleware('can:publish,publication')->name('unpublish');
                        Route::delete('/', [ObservatoryPublicationController::class, 'destroy'])->middleware('can:delete,publication')->name('destroy');
                    });
                });

                Route::prefix('indicateurs')->name('indicators.')->middleware(Authorize::using('viewAny', Indicator::class))->group(function () {
                    Route::get('/', [IndicatorController::class, 'index'])->name('index');
                    Route::get('/nouveau', [IndicatorController::class, 'create'])->middleware('can:create,'.Indicator::class)->name('create');
                    Route::post('/', [IndicatorController::class, 'store'])->middleware('can:create,'.Indicator::class)->name('store');
                    Route::get('/import', [IndicatorController::class, 'import'])->middleware('can:import,'.Indicator::class)->name('import');
                    Route::post('/import', [IndicatorController::class, 'preview'])->middleware('can:import,'.Indicator::class)->name('preview');
                    Route::post('/import/enregistrement', [IndicatorController::class, 'apply'])->middleware('can:import,'.Indicator::class)->name('apply');
                    Route::get('/{indicator}/modifier', [IndicatorController::class, 'edit'])->whereUuid('indicator')->middleware('can:update,indicator')->name('edit');
                    Route::put('/{indicator}', [IndicatorController::class, 'update'])->whereUuid('indicator')->middleware('can:update,indicator')->name('update');
                    Route::delete('/{indicator}', [IndicatorController::class, 'destroy'])->whereUuid('indicator')->middleware('can:delete,indicator')->name('destroy');
                });
            });

            // Assistance : tickets des chargeurs et des invités, fil complet avec les notes internes (App\Actions\Ticket).
            Route::prefix('tickets')->name('tickets.')->middleware(['can:admin.tickets', Authorize::using('viewAny', Ticket::class)])->group(function () {
                Route::get('/', [TicketController::class, 'index'])->name('index');

                // Lien de l'e-mail TicketToHandle : admin/tickets/{uuid}.
                Route::prefix('{ticket}')->whereUuid('ticket')->group(function () {
                    Route::get('/', [TicketController::class, 'show'])->name('show');
                    Route::get('/piece-jointe', [TicketController::class, 'attachment'])->name('attachment');
                    Route::get('/messages/{message}/piece-jointe', [TicketController::class, 'messageAttachment'])->whereUuid('message')->name('messages.attachment');
                    Route::post('/prise-en-charge', [TicketController::class, 'take'])->name('take');
                    Route::post('/attribution', [TicketController::class, 'assign'])->name('assign');
                    Route::post('/reponse', [TicketController::class, 'answer'])->name('answer');
                    Route::post('/note', [TicketController::class, 'note'])->name('note');
                    Route::post('/resolution', [TicketController::class, 'resolve'])->name('resolve');
                });
            });

            // Notifications : envois ciblés de l'OIC en push et par e-mail, et leur historique (SendNotificationBroadcast).
            Route::prefix('notifications')->name('notifications.')->middleware(['can:admin.notifications', Authorize::using('viewAny', NotificationBroadcast::class)])->group(function () {
                Route::get('/', [NotificationBroadcastController::class, 'index'])->name('index');
                Route::post('/', [NotificationBroadcastController::class, 'store'])->middleware('can:create,'.NotificationBroadcast::class)->name('store');
                Route::get('/{broadcast}', [NotificationBroadcastController::class, 'show'])->whereUuid('broadcast')->middleware('can:view,broadcast')->name('show');
            });

            // Paiements : transactions, journal du prestataire, reçus, remboursements enregistrés, export comptable.
            Route::prefix('paiements')->name('payments.')->middleware(['can:admin.payments', Authorize::using('viewAny', Payment::class)])->group(function () {
                Route::get('/', [PaymentController::class, 'index'])->name('index');
                Route::get('/export', [PaymentController::class, 'export'])->middleware('can:export,'.Payment::class)->name('export');

                // Lien de l'e-mail PaymentNeedsRegularization : admin/paiements/{uuid}.
                Route::prefix('{payment}')->whereUuid('payment')->group(function () {
                    Route::get('/', [PaymentController::class, 'show'])->middleware('can:view,payment')->name('show');
                    Route::get('/recu', [PaymentController::class, 'receipt'])->name('receipt');
                    Route::post('/remboursement', [PaymentController::class, 'refund'])->name('refund');
                });
            });

            // Agents
            Route::prefix('agents')->name('staff.')->middleware('can:admin.staff')->group(function () {
                Route::get('/', [StaffController::class, 'index'])->name('index');
                Route::get('/{agent}', [StaffController::class, 'show'])->whereUuid('agent')->name('show');

                // Mot de passe demandé avant la saisie, plutôt qu'à l'envoi.
                Route::middleware('password.confirm')->group(function () {
                    Route::get('/nouveau', [StaffController::class, 'create'])->name('create');
                    Route::get('/{agent}/modifier', [StaffController::class, 'edit'])->whereUuid('agent')->name('edit');
                });

                Route::middleware([ReturnToAgentAfterPassword::class, 'password.confirm'])->group(function () {
                    Route::post('/', [StaffController::class, 'store'])->name('store');
                    Route::put('/{agent}', [StaffController::class, 'update'])->whereUuid('agent')->name('update');
                    Route::post('/{agent}/lien-activation', [StaffController::class, 'sendActivationLink'])->whereUuid('agent')->name('activation-link');
                    Route::post('/{agent}/desactivation', [StaffController::class, 'deactivate'])->whereUuid('agent')->name('deactivate');
                    Route::post('/{agent}/reactivation', [StaffController::class, 'reactivate'])->whereUuid('agent')->name('reactivate');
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
