<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Payment\StartPayment;
use App\Actions\ShipperCard\RequestShipperCard;
use App\Actions\ShipperCard\RequestShipperCardRenewal;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\CardScreen;
use App\Http\Controllers\Portail\Support\ObservatoryScreen;
use App\Http\Controllers\Portail\Support\SeminarScreen;
use App\Models\Payment;
use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use App\Models\ShipperCard;
use App\Services\Payment\FakePaymentGateway;
use App\Support\Files\PrivateFile;
use App\Support\Shipper\Overview;
use App\Support\ShipperCard\CardAbilities;
use App\Support\ShipperCard\CardQrCode;
use App\Support\ShipperCard\CardValidity;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Carte du chargeur de la structure active et services d'accompagnement (App-CarteChargeur.dc.html) : demande,
 * renouvellement, paiement, PDF et reçu de la carte ; calendrier et inscriptions aux séminaires (SeminarController) ;
 * publications et indicateurs de l'Observatoire. Chaque action refait ses contrôles ; une transition impossible revient
 * avec un message (bootstrap/app.php). SYSANEV reste « à venir ».
 */
class CardController extends Controller
{
    public function __construct(private CardScreen $screen, private SeminarScreen $seminars, private ObservatoryScreen $observatory) {}

    public function show(Request $request): View
    {
        $user = $request->user();
        $organization = $user->currentOrganization();
        $card = (new Overview($organization))->card()?->setRelation('organization', $organization);
        $payment = $card?->requestPayment();
        $registrations = $this->seminars->registrations($organization)->each->setRelation('organization', $organization);
        $sessions = $this->seminars->sessions();
        $opened = $sessions->firstWhere('uuid', $request->query('inscription'));

        return view('portail.app.card', [
            'organization' => $organization,
            'card' => $card,
            'state' => $this->screen->state($card),
            'screen' => $this->screen,
            'can' => $card ? CardAbilities::for($user, $card) : null,
            'canRequest' => CardAbilities::canRequest($user, $organization, $card),
            'blockers' => $this->screen->blockers($user, $organization),
            'qrCode' => $card ? CardQrCode::dataUri($card) : null,
            'pdfReady' => $card !== null && $this->screen->pdfReady($user, $card),
            'payment' => $payment,
            'isPaid' => $card?->hasConfirmedPayment() ?? false,
            'receipt' => $this->screen->receiptUrl($payment),
            'simulated' => $payment?->status === PaymentStatus::Pending && $payment->provider === FakePaymentGateway::NAME,
            'fee' => CardValidity::fee(),
            'months' => CardValidity::months(),
            'members' => $organization->members()->count(),
            'documents' => $this->screen->documents($organization),
            'seminars' => $this->seminars,
            'sessions' => $sessions,
            'registrations' => $registrations,
            'registeredBySession' => $this->seminars->registeredBySession($registrations),
            'registrable' => $sessions->filter(fn (SeminarSession $session) => $this->seminars->canRegister($user, $organization, $session))->keyBy('uuid'),
            'openedSession' => $opened && $this->seminars->canRegister($user, $organization, $opened) ? $opened->uuid : null,
            'canEnroll' => Gate::allows('create', [SeminarRegistration::class, $organization]),
            'seminarBlockers' => $this->screen->blockers($user, $organization, 'seminars'),
            'seminarTab' => session('seminar_tab') === 'mine' ? 'mine' : 'calendar',
            'publications' => $this->observatory->publications($user),
            'indicators' => $this->observatory->indicators(),
        ]);
    }

    /** Première demande de carte. Un second envoi est refusé par l'action (`shipper_card.already_exists`). */
    public function store(Request $request, RequestShipperCard $requestCard): RedirectResponse
    {
        $requestCard->handle($request->user()->currentOrganization(), $request->user());

        return to_route('app.card')->with('success', __('portail.card.flash.requested'));
    }

    public function renew(Request $request, RequestShipperCardRenewal $renew): RedirectResponse
    {
        $renew->handle($this->card($request), $request->user());

        return to_route('app.card')->with('success', __('portail.card.flash.renewal_requested'));
    }

    public function pay(Request $request, StartPayment $start): RedirectResponse
    {
        $key = $request->validate(['cle' => ['required', 'uuid']])['cle'];
        $payment = $start->handle($this->card($request), $request->user(), $key);

        return $payment->provider === FakePaymentGateway::NAME
            ? redirect(route('app.card').'#paiement')
            : redirect()->away($payment->checkout_url);
    }

    /** Adresse signée (CardScreen::pdfUrl()) ; expirée, elle ramène à la carte, où un nouveau lien est prêt. */
    public function pdf(Request $request): StreamedResponse|RedirectResponse
    {
        $card = $this->card($request);
        abort_unless($this->screen->pdfReady($request->user(), $card), 404);

        return $request->hasValidSignature()
            ? PrivateFile::download($card->pdf_path, 'carte-chargeur-'.(str($card->number)->slug() ?: $card->uuid).'.pdf')
            : to_route('app.card')->with('error', __('portail.bsc.flash.link_expired'));
    }

    /** Reçu d'un paiement de la carte de la structure active seulement. */
    public function receipt(Request $request, Payment $payment): StreamedResponse|RedirectResponse
    {
        $card = $this->card($request);
        abort_unless($payment->payable_type === $card->getMorphClass() && (int) $payment->payable_id === $card->id, 404);
        Gate::authorize('view', $payment);
        abort_unless(PrivateFile::exists($payment->receipt_path), 404);

        return $request->hasValidSignature()
            ? PrivateFile::download($payment->receipt_path, 'recu-carte-chargeur.pdf')
            : to_route('app.card')->with('error', __('portail.bsc.flash.link_expired'));
    }

    /** Carte de la structure active : 404 sans carte. */
    private function card(Request $request): ShipperCard
    {
        $organization = $request->user()->currentOrganization();

        return $organization->shipperCards()->firstOrFail()->setRelation('organization', $organization);
    }
}
