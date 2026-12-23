<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Seminar\ConfirmSeminarRegistration;
use App\Actions\Seminar\RefuseSeminarRegistration;
use App\Actions\Seminar\RegenerateSeminarCertificate;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SeminarReasonRequest;
use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use App\Support\Admin\QueueCounts;
use App\Support\Files\PrivateFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Inscriptions d'une session (rôle training_officer) : confirmation, refus avec motif, attestation (régénération,
 * téléchargement). L'inscription est cherchée dans la session de l'adresse (404 sinon). Retour à la page d'origine,
 * pour garder l'onglet et la pagination de la liste.
 */
class SeminarRegistrationController extends Controller
{
    /** Refus `seminar.payment_required` : une inscription payante se confirme par son paiement. */
    public function confirm(Request $request, SeminarSession $session, SeminarRegistration $registration, ConfirmSeminarRegistration $action): RedirectResponse
    {
        return $this->run($session, fn () => $action->handle($registration, $request->user()),
            'Inscription '.$registration->reference.' confirmée. La structure et le participant en sont prévenus.');
    }

    public function refuse(SeminarReasonRequest $request, SeminarSession $session, SeminarRegistration $registration, RefuseSeminarRegistration $action): RedirectResponse
    {
        return $this->run($session, fn () => $action->handle($registration, $request->user(), $request->reason()),
            'Inscription '.$registration->reference.' refusée. La structure et le participant en sont prévenus, avec le motif ; la place est libérée.');
    }

    public function regenerateCertificate(Request $request, SeminarSession $session, SeminarRegistration $registration, RegenerateSeminarCertificate $action): RedirectResponse
    {
        return $this->run($session, fn () => $action->handle($registration, $request->user()),
            'L’attestation de '.$registration->reference.' est en cours de préparation. Rechargez la page dans un instant pour la télécharger.');
    }

    /** Attestation d'un participant présent, lue par l'agent (`downloadCertificate`). */
    public function certificate(SeminarSession $session, SeminarRegistration $registration): StreamedResponse|RedirectResponse
    {
        Gate::authorize('downloadCertificate', $registration);

        if (! $registration->deservesCertificate() || ! $registration->hasCertificate()) {
            return redirect()->back(fallback: route('admin.seminars.show', $session))
                ->with('error', __($registration->deservesCertificate() ? 'domain.seminar_certificate_pending' : 'domain.seminar_no_certificate'));
        }

        return PrivateFile::download($registration->certificate_path, 'attestation-'.(Str::slug((string) $registration->reference) ?: $registration->uuid).'.pdf');
    }

    /** @param  callable(): mixed  $action */
    private function run(SeminarSession $session, callable $action, string $success): RedirectResponse
    {
        $response = redirect()->back(fallback: route('admin.seminars.show', $session));

        try {
            $action();
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        Cache::forget(QueueCounts::CACHE_KEY);

        return $response->with('success', $success);
    }
}
