<?php

namespace App\Actions\Seminar;

use App\Events\SeminarRegistrationChanged;
use App\Models\SeminarRegistration;
use App\Support\Files\PrivateFile;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/**
 * Attestation de participation en PDF (modèle minimal provisoire, mentions [à fournir]), pour un participant présent
 * seulement. Sans effet si le fichier existe (sauf `$force`). La première attestation prévient le chargeur.
 */
class GenerateSeminarCertificate
{
    public function handle(SeminarRegistration $registration, bool $force = false): SeminarRegistration
    {
        $registration->refresh();

        if (! $registration->deservesCertificate() || (! $force && PrivateFile::exists($registration->certificate_path))) {
            return $registration;
        }

        $registration->load(['session', 'organization']);
        $first = $registration->certificate_path === null;
        $path = "seminars/{$registration->session->uuid}/attestation-{$registration->uuid}.pdf";
        $pdf = Pdf::loadView('pdf.seminar-certificate', ['registration' => $registration])->setOption('isFontSubsettingEnabled', true);
        Storage::disk('private')->put($path, $pdf->output());
        $registration->forceFill(['certificate_path' => $path])->save();
        $registration->logActivity('seminar_registration.certificate_generated');

        if ($first) {
            SeminarRegistrationChanged::dispatch($registration, SeminarRegistrationChanged::CERTIFICATE_READY);
        }

        return $registration;
    }
}
