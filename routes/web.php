<?php

use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\ObservatoryPublicationDownloadController;
use App\Http\Controllers\Portail\AccessController;
use App\Http\Controllers\Portail\App\BscController;
use App\Http\Controllers\Portail\App\BscFileController;
use App\Http\Controllers\Portail\App\CardController;
use App\Http\Controllers\Portail\App\ConvoyController;
use App\Http\Controllers\Portail\App\DashboardController;
use App\Http\Controllers\Portail\App\DutController;
use App\Http\Controllers\Portail\App\FieldController;
use App\Http\Controllers\Portail\App\FreightCapacityController;
use App\Http\Controllers\Portail\App\FreightController;
use App\Http\Controllers\Portail\App\FreightProposalController;
use App\Http\Controllers\Portail\App\NotificationController;
use App\Http\Controllers\Portail\App\OrganizationController;
use App\Http\Controllers\Portail\App\OrganizationDocumentController;
use App\Http\Controllers\Portail\App\OrganizationMemberController;
use App\Http\Controllers\Portail\App\SeminarController;
use App\Http\Controllers\Portail\App\TicketController;
use App\Http\Controllers\Portail\App\VehicleController;
use App\Http\Controllers\Portail\ComponentDemoController;
use App\Http\Controllers\Portail\CorrectEmailController;
use App\Http\Controllers\Portail\GuestTicketController;
use App\Http\Controllers\Portail\HelpController;
use App\Http\Controllers\Portail\HomeController;
use App\Http\Controllers\Portail\InvitationController;
use App\Http\Controllers\Portail\LocaleController;
use App\Http\Controllers\Portail\ServiceController;
use App\Http\Controllers\Portail\TrackingController;
use App\Http\Controllers\Portail\VerificationController;
use App\Http\Middleware\CheckShownOrganization;
use App\Http\Middleware\KeepAddressPrivate;
use Illuminate\Support\Facades\Route;

/*
| Portail web (docs/portail/ecrans.md). Chaque URL existe aussi en anglais sous /en, avec le même
| nom de route : voir App\Http\Middleware\LocalizePortail.
*/

// Espace invité
Route::get('/', HomeController::class)->name('home');
Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
Route::get('/services/{service:slug}', [ServiceController::class, 'show'])->name('services.show');
// Document publié (module Documents, portail-api) : 404 s'il n'est pas publié, retiré ou sans fichier.
Route::get('/documents/{document:uuid}', DocumentDownloadController::class)->whereUuid('document')->middleware('throttle:60,1,download-document')->name('documents.download');
// Publication de l'Observatoire (portail-api) : publique pour tous, réservée aux chargeurs connectés ; 404 sinon.
Route::get('/observatoire/publications/{publication:uuid}', ObservatoryPublicationDownloadController::class)->whereUuid('publication')->middleware('throttle:60,1,download-publication')->name('observatory.publications.download');
Route::get('/aide', HelpController::class)->name('help');
// Ticket sans compte (OpenGuestTicket : champ piège, délai de saisie et limites par adresse IP et par e-mail).
Route::post('/aide/tickets', [GuestTicketController::class, 'store'])->middleware('throttle:20,1,guest-ticket')->name('help.tickets.store');
// Suivi par le lien signé des e-mails (GuestTicketLink::ROUTE) ; lien expiré ou altéré : page « lien expiré » (bootstrap/app.php).
Route::controller(GuestTicketController::class)->prefix('aide/tickets/{ticket}')->whereUuid('ticket')->name('help.tickets.')
    ->middleware([KeepAddressPrivate::class, 'throttle:60,1,guest-ticket-page', 'signed'])->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/reponse', 'reply')->name('reply');
        Route::post('/cloture', 'close')->name('close');
        Route::get('/piece-jointe', 'attachment')->name('attachment');
        Route::get('/messages/{message}/piece-jointe', 'messageAttachment')->whereUuid('message')->name('messages.attachment');
    });
// QR code d'un DUT : jamais en cache, car un DUT peut être annulé. Limite large : un réseau mobile partage ses adresses IP.
Route::get('/verifier/dut/{token}', [VerificationController::class, 'dut'])->middleware([KeepAddressPrivate::class, 'throttle:60,1,verify-dut'])->name('verify.dut');
// Suivi partagé d'un convoi (ShareConvoy) : mêmes précautions que le QR code d'un DUT.
Route::get('/suivi/{token}', TrackingController::class)->middleware([KeepAddressPrivate::class, 'throttle:60,1,track-convoy'])->name('track');
// QR code de la carte du chargeur : mêmes précautions que celui d'un DUT (une carte peut être suspendue).
Route::get('/verifier/carte/{token}', [VerificationController::class, 'card'])->middleware([KeepAddressPrivate::class, 'throttle:60,1,verify-card'])->name('verify.card');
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

// Invitation d'un membre (MemberInvited::PATH), pour un invité comme pour une personne connectée, même sans structure
Route::controller(InvitationController::class)->prefix('invitation/{token}')->name('invitation.')->middleware(KeepAddressPrivate::class)->group(function () {
    Route::get('/', 'show')->middleware('throttle:10,1,invitation')->name('show');
    Route::post('/', 'accept')->middleware(['auth', 'throttle:auth'])->name('accept');
    Route::post('/inscription', 'register')->middleware(['guest', 'throttle:auth'])->name('register');
    Route::post('/autre-compte', 'switchAccount')->middleware('throttle:auth')->name('switch');
});

// Espace chargeur : type « shipper » et structure rattachée
Route::middleware(['auth', 'verified', 'shipper'])->prefix('espace')->name('app.')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::controller(BscController::class)->prefix('bsc')->name('bsc.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nouveau', 'create')->name('create');
        Route::post('/nouveau', 'store')->middleware(CheckShownOrganization::class)->name('store');

        // Un dossier : 404 hors de la structure (BscRequestPolicy::view) ; pièces et paiements cherchés dans ce dossier
        Route::prefix('{bsc}')->whereUuid('bsc')->middleware('can:view,bsc')->scopeBindings()->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/etape/{step}', 'step')->where('step', '[1-5]')->name('step');
            Route::put('/etape/{step}', 'update')->where('step', '[12]')->name('update');
            Route::post('/envoi', 'submit')->name('submit');
            Route::post('/annulation', 'cancel')->name('cancel');
            Route::post('/nouvelle-demande', 'duplicate')->name('duplicate');
            Route::post('/paiement', 'pay')->name('pay');

            Route::controller(BscFileController::class)->group(function () {
                Route::post('/pieces', 'store')->name('documents.store');
                Route::delete('/pieces/{document}', 'destroy')->whereUuid('document')->name('documents.destroy');
                // Adresses signées, créées par BscScreen::fileUrl()
                Route::get('/pieces/{document}', 'document')->whereUuid('document')->name('documents.show');
                Route::get('/pdf', 'pdf')->name('pdf');
                Route::get('/paiements/{payment}/recu', 'receipt')->whereUuid('payment')->name('receipt');
            });
        });
    });

    Route::controller(DutController::class)->prefix('dut')->name('dut.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nouveau', 'create')->name('create');
        Route::post('/nouveau', 'store')->middleware(CheckShownOrganization::class)->name('store');

        // Un dossier : 404 hors de la structure (DutDocumentPolicy::view)
        Route::prefix('{dut}')->whereUuid('dut')->middleware('can:view,dut')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/modification', 'edit')->name('edit');
            Route::put('/modification', 'update')->name('update');
            Route::get('/verification', 'review')->name('review');
            Route::post('/emission', 'issue')->name('issue');
            Route::post('/depart', 'depart')->name('depart');
            Route::post('/arrivee', 'deliver')->name('deliver');
            Route::post('/annulation', 'cancel')->name('cancel');
            Route::get('/pdf', 'pdf')->name('pdf'); // adresse signée, créée par DutScreen::pdfUrl()
        });
    });

    Route::controller(ConvoyController::class)->prefix('convois')->name('convoys.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/positions', 'latest')->name('latest'); // JSON, interrogé toutes les 30 secondes
        Route::get('/nouveau', 'create')->name('create');
        Route::post('/nouveau', 'store')->middleware(CheckShownOrganization::class)->name('store');

        Route::controller(VehicleController::class)->prefix('vehicules')->group(function () {
            Route::get('/', 'index')->name('vehicles');
            Route::post('/', 'store')->middleware(CheckShownOrganization::class)->name('vehicles.store');
        });

        // Un convoi : 404 hors de la structure (ConvoyPolicy::view)
        Route::prefix('{convoy}')->whereUuid('convoy')->middleware('can:view,convoy')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/positions', 'positions')->name('positions'); // JSON
            Route::post('/depart', 'depart')->name('depart');
            Route::post('/arrivee', 'arrive')->name('arrive');
            Route::post('/annulation', 'cancel')->name('cancel');
            Route::post('/partage', 'share')->name('share');
        });
    });

    Route::prefix('fret')->name('freight.')->group(function () {
        Route::get('/', [FreightController::class, 'index'])->name('index');

        Route::controller(FreightController::class)->prefix('offres')->name('offers.')->group(function () {
            Route::get('/nouvelle', 'create')->name('create');
            Route::post('/nouvelle', 'store')->middleware(CheckShownOrganization::class)->name('store');

            // Une offre : 404 à qui ne peut pas la lire (FreightOfferPolicy::view) ; propositions cherchées dans l'offre
            Route::prefix('{offer}')->whereUuid('offer')->middleware('can:view,offer')->scopeBindings()->group(function () {
                Route::get('/', 'show')->name('show');
                Route::get('/modification', 'edit')->name('edit');
                Route::put('/modification', 'update')->name('update');
                Route::post('/publication', 'publish')->name('publish');
                Route::post('/annulation', 'cancel')->name('cancel');
                Route::post('/cloture', 'close')->name('close');

                Route::controller(FreightProposalController::class)->prefix('propositions')->name('proposals.')->group(function () {
                    Route::post('/', 'store')->middleware(CheckShownOrganization::class)->name('store');
                    Route::post('/{proposal}/acceptation', 'accept')->whereUuid('proposal')->name('accept');
                    Route::post('/{proposal}/refus', 'reject')->whereUuid('proposal')->name('reject');
                    Route::post('/{proposal}/retrait', 'withdraw')->whereUuid('proposal')->name('withdraw');
                });
            });
        });

        Route::controller(FreightCapacityController::class)->prefix('camions')->name('capacities.')->group(function () {
            Route::post('/', 'store')->middleware(CheckShownOrganization::class)->name('store');
            Route::post('/{capacity}/cloture', 'close')->whereUuid('capacity')->middleware('can:view,capacity')->name('close');
        });
    });

    Route::controller(FieldController::class)->prefix('terrain')->name('field.')->group(function () {
        Route::get('/{type?}', 'index')->whereIn('type', array_keys(FieldController::TYPES))->name('index');
        Route::post('/{type}', 'store')->whereIn('type', array_keys(FieldController::TYPES))->middleware(CheckShownOrganization::class)->name('store');

        // Une demande : 404 hors de la structure (FieldRequestPolicy::view) ; paiements cherchés dans cette demande
        Route::prefix('demandes/{fieldRequest}')->whereUuid('fieldRequest')->middleware('can:view,fieldRequest')->scopeBindings()->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/modification', 'edit')->name('edit');
            Route::put('/modification', 'update')->name('update');
            Route::post('/envoi', 'submit')->name('submit');
            Route::post('/annulation', 'cancel')->name('cancel');
            Route::post('/paiement', 'pay')->name('pay');
            Route::get('/paiements/{payment}/recu', 'receipt')->whereUuid('payment')->name('receipt'); // adresse signée
        });
    });
    // Carte de la structure active (une par structure) : aucune adresse ne désigne la carte d'une autre structure.
    Route::get('/carte', [CardController::class, 'show'])->name('card');
    Route::controller(CardController::class)->prefix('carte')->name('card.')->group(function () {
        Route::post('/demande', 'store')->middleware(CheckShownOrganization::class)->name('store');
        Route::post('/renouvellement', 'renew')->middleware(CheckShownOrganization::class)->name('renew');
        Route::post('/paiement', 'pay')->middleware(CheckShownOrganization::class)->name('pay');
        Route::get('/pdf', 'pdf')->name('pdf'); // adresse signée
        Route::get('/paiements/{payment}/recu', 'receipt')->whereUuid('payment')->name('receipt'); // adresse signée
    });
    // Séminaires, affichés dans /espace/carte#seminaires : inscriptions de la structure active seulement (404 sinon).
    Route::controller(SeminarController::class)->prefix('seminaires')->name('seminars.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/{session}/inscriptions', 'register')->whereUuid('session')->middleware(CheckShownOrganization::class)->name('register');
        Route::post('/inscriptions/{registration}/annulation', 'cancel')->whereUuid('registration')->name('cancel');
        Route::post('/inscriptions/{registration}/paiement', 'pay')->whereUuid('registration')->middleware(CheckShownOrganization::class)->name('pay');
        Route::get('/inscriptions/{registration}/attestation', 'certificate')->whereUuid('registration')->name('certificate'); // adresse signée
    });

    // Notifications en base de la personne connectée (404 pour celle d'une autre personne)
    Route::controller(NotificationController::class)->prefix('notifications')->name('notifications')->group(function () {
        Route::get('/', 'index');
        Route::post('/lecture', 'readAll')->name('.read-all');
        Route::get('/{notification}', 'open')->whereUuid('notification')->name('.open');
        Route::post('/{notification}/lecture', 'read')->whereUuid('notification')->name('.read');
    });
    Route::view('/profil', 'portail.app.profile')->name('profile');

    Route::get('/structure', [OrganizationController::class, 'show'])->name('organization');
    // Envois : 404 hors de la structure (OrganizationPolicy) ; pièces, membres et invitations cherchés dans cette structure
    Route::prefix('structure/{organization}')->whereUuid('organization')->middleware('can:view,organization')->scopeBindings()->name('organization.')->group(function () {
        Route::controller(OrganizationController::class)->group(function () {
            Route::put('/coordonnees', 'contact')->middleware('can:updateContact,organization')->name('contact');
            Route::put('/informations', 'identity')->middleware('can:changeIdentity,organization')->name('identity');
            Route::post('/renvoi', 'resubmit')->middleware('can:resubmit,organization')->name('resubmit');
            Route::post('/activation', 'activate')->middleware('can:activate,organization')->name('activate');
            Route::post('/depart', 'leave')->middleware('can:leave,organization')->name('leave');
        });

        Route::controller(OrganizationDocumentController::class)->prefix('pieces')->name('documents.')->group(function () {
            Route::post('/', 'store')->middleware('can:manageDocuments,organization')->name('store');
            Route::get('/{document}', 'show')->whereUuid('document')->name('show'); // adresse signée
            Route::post('/{document}/remplacement', 'replace')->whereUuid('document')->middleware('can:manageDocuments,organization')->name('replace');
            Route::delete('/{document}', 'destroy')->whereUuid('document')->middleware('can:manageDocuments,organization')->name('destroy');
        });

        Route::controller(OrganizationMemberController::class)->middleware('can:manageMembers,organization')->group(function () {
            Route::put('/membres/{member}', 'update')->whereUuid('member')->name('members.update');
            Route::delete('/membres/{member}', 'destroy')->whereUuid('member')->name('members.destroy');
            Route::post('/invitations', 'invite')->name('invitations.store');
            Route::post('/invitations/{invitation}/renvoi', 'resend')->whereUuid('invitation')->name('invitations.resend');
            Route::delete('/invitations/{invitation}', 'cancel')->whereUuid('invitation')->name('invitations.destroy');
        });
    });

    // Assistance : tickets de la structure active ; un ticket hors des structures de la personne donne 404 (TicketPolicy::view).
    Route::controller(TicketController::class)->prefix('assistance')->name('tickets.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nouveau', 'create')->name('create');
        Route::post('/nouveau', 'store')->middleware(CheckShownOrganization::class)->name('store');

        Route::prefix('{ticket}')->whereUuid('ticket')->middleware('can:view,ticket')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/reponse', 'reply')->name('reply');
            Route::post('/cloture', 'close')->name('close');
            Route::get('/piece-jointe', 'attachment')->name('attachment');
            Route::get('/messages/{message}/piece-jointe', 'messageAttachment')->whereUuid('message')->name('messages.attachment');
        });
    });
});

// Démonstration des composants : 404 hors environnement local
Route::get('/_portail/composants', ComponentDemoController::class)->name('portail.components');
