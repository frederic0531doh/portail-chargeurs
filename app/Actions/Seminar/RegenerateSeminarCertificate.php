<?php

namespace App\Actions\Seminar;

use App\Exceptions\ActionRefused;
use App\Jobs\Seminar\GenerateSeminarCertificateJob;
use App\Models\SeminarRegistration;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Refait l'attestation d'un participant présent (agent), en file : après une correction du modèle ou une panne. */
class RegenerateSeminarCertificate
{
    public function handle(SeminarRegistration $registration, User $agent): void
    {
        Gate::forUser($agent)->authorize('regenerateCertificate', $registration);

        if (! $registration->fresh()->deservesCertificate()) {
            throw ActionRefused::because('seminar.no_certificate');
        }

        $registration->logActivity('seminar_registration.certificate_regenerated', by: $agent);
        GenerateSeminarCertificateJob::start($registration, force: true);
    }
}
