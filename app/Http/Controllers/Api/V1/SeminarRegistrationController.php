<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Seminar\CancelSeminarRegistration;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Seminar\ListSeminarRegistrationRequest;
use App\Http\Resources\V1\SeminarRegistrationResource;
use App\Models\SeminarRegistration;
use App\Support\Files\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Routes d'une inscription : `can:view,registration` (routes/api.php) répond 404 hors de ses structures. */
class SeminarRegistrationController extends Controller
{
    public const RELATIONS = ['session', 'organization', 'payments'];

    /** Inscriptions de la structure active. Filtres `filter[status]` (valeurs séparées par des virgules) et `filter[session]`. */
    public function index(ListSeminarRegistrationRequest $request): AnonymousResourceCollection
    {
        $query = $request->user()->currentOrganization()->seminarRegistrations()->with(self::RELATIONS);

        if ($statuses = $request->statuses()) {
            $query->whereIn('status', $statuses);
        }

        if ($session = $request->validated('filter.session')) {
            $query->whereHas('session', fn ($query) => $query->where('uuid', $session));
        }

        return SeminarRegistrationResource::collection($request->paginate($query));
    }

    public function show(SeminarRegistration $registration): SeminarRegistrationResource
    {
        return new SeminarRegistrationResource($registration->load(self::RELATIONS));
    }

    /** Annulation par le chargeur, jusqu'au délai d'annulation ; la place est libérée. */
    public function destroy(Request $request, SeminarRegistration $registration, CancelSeminarRegistration $cancel): SeminarRegistrationResource
    {
        return new SeminarRegistrationResource($cancel->handle($registration, $request->user())->load(self::RELATIONS));
    }

    /** Adresse signée de l'attestation, valable 15 minutes. Participant présent seulement. */
    public function certificate(Request $request, SeminarRegistration $registration): JsonResponse
    {
        Gate::authorize('downloadCertificate', $registration);
        $this->ensureCertificate($registration);
        $expires = now()->addMinutes(PrivateFile::LINK_MINUTES);

        return response()->json(['data' => [
            'download_url' => url()->temporarySignedRoute('api.v1.seminars.registrations.certificate.download', $expires, ['registration' => $registration->uuid]),
            'expires_at' => $expires->toIso8601String(),
        ]]);
    }

    /** Fichier PDF. Adresse fournie par `GET /seminars/registrations/{uuid}/certificate`. */
    public function downloadCertificate(SeminarRegistration $registration): StreamedResponse
    {
        Gate::authorize('downloadCertificate', $registration);
        $this->ensureCertificate($registration);

        return PrivateFile::download($registration->certificate_path, 'attestation-'.str($registration->reference)->slug().'.pdf');
    }

    private function ensureCertificate(SeminarRegistration $registration): void
    {
        if (! $registration->deservesCertificate()) {
            throw ActionRefused::because('seminar.no_certificate');
        }

        if (! $registration->hasCertificate()) {
            throw ActionRefused::because('seminar.certificate_pending', retryAfter: 30);
        }
    }
}
