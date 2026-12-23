<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Payment\StartPayment;
use App\Actions\Seminar\CancelSeminarRegistration;
use App\Actions\Seminar\RegisterSeminarParticipant;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portail\Seminar\RegisterParticipantRequest;
use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use App\Services\Payment\FakePaymentGateway;
use App\Support\Files\PrivateFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Séminaires de formation de l'espace chargeur, affichés dans /espace/carte#seminaires (App-CarteChargeur.dc.html) :
 * inscription, annulation, paiement et attestation. Chaque action refait ses contrôles ; une inscription d'une autre
 * structure que la structure active donne 404.
 */
class SeminarController extends Controller
{
    /** Ancre des séminaires, vers laquelle pointent aussi les e-mails de notification. */
    public const ANCHOR = '#seminaires';

    public function index(): RedirectResponse
    {
        return redirect()->to(route('app.card').self::ANCHOR);
    }

    /**
     * Session complète ou doublon : le formulaire est rouvert avec la saisie et l'explication. Une session non publiée
     * n'existe pas pour le chargeur.
     */
    public function register(RegisterParticipantRequest $request, SeminarSession $session, RegisterSeminarParticipant $register): RedirectResponse
    {
        abort_unless($session->is_published, 404);

        try {
            $registration = $register->handle($session, $request->user()->currentOrganization(), $request->user(), $request->validated());
        } catch (ActionRefused $refused) {
            $field = $refused->errorCode === 'seminar.already_registered' ? 'participant_email' : 'inscription';

            return redirect()->to(route('app.card', ['inscription' => $session->uuid]).'#inscription')
                ->withInput($request->only(['participant_name', 'participant_email', 'participant_phone']))
                ->withErrors([$field => $refused->getMessage()]);
        }

        return $this->back(__('portail.seminars.flash.registered', ['reference' => $registration->reference]));
    }

    public function cancel(Request $request, string $registration, CancelSeminarRegistration $cancel): RedirectResponse
    {
        $registration = $cancel->handle($this->registration($request, $registration), $request->user());

        return $this->back(__('portail.seminars.flash.cancelled', ['reference' => $registration->reference]));
    }

    public function pay(Request $request, string $registration, StartPayment $start): RedirectResponse
    {
        $key = $request->validate(['cle' => ['required', 'uuid']])['cle'];
        $payment = $start->handle($this->registration($request, $registration), $request->user(), $key);

        return $payment->provider === FakePaymentGateway::NAME
            ? redirect()->to(route('app.card').self::ANCHOR)->with('seminar_tab', 'mine')
            : redirect()->away($payment->checkout_url);
    }

    /** Adresse signée (SeminarScreen::certificateUrl()) ; présents seulement. Expirée, elle ramène à la liste. */
    public function certificate(Request $request, string $registration): StreamedResponse|RedirectResponse
    {
        $registration = $this->registration($request, $registration);
        Gate::authorize('downloadCertificate', $registration);

        $refusal = match (true) {
            ! $registration->deservesCertificate() => 'seminar_no_certificate',
            ! $registration->hasCertificate() => 'seminar_certificate_pending',
            ! $request->hasValidSignature() => null,
            default => false,
        };

        return match ($refusal) {
            false => PrivateFile::download($registration->certificate_path, 'attestation-'.str($registration->reference)->slug().'.pdf'),
            null => $this->back(error: __('portail.bsc.flash.link_expired')),
            default => $this->back(error: __('domain.'.$refusal)),
        };
    }

    /** Inscription de la structure active : 404 sinon. */
    private function registration(Request $request, string $uuid): SeminarRegistration
    {
        $organization = $request->user()->currentOrganization();

        return $organization->seminarRegistrations()->where('uuid', $uuid)->with('session')->firstOrFail()
            ->setRelation('organization', $organization);
    }

    /** Retour à la liste des inscriptions de la structure. */
    private function back(?string $success = null, ?string $error = null): RedirectResponse
    {
        return redirect()->to(route('app.card').self::ANCHOR)->with('seminar_tab', 'mine')
            ->with(array_filter(['success' => $success, 'error' => $error]));
    }
}
