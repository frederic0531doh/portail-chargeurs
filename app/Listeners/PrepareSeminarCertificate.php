<?php

namespace App\Listeners;

use App\Events\SeminarRegistrationChanged;
use App\Jobs\Seminar\GenerateSeminarCertificateJob;

/** Participant présent : attestation préparée en file. */
class PrepareSeminarCertificate
{
    public function handle(SeminarRegistrationChanged $event): void
    {
        if ($event->change === SeminarRegistrationChanged::ATTENDED) {
            GenerateSeminarCertificateJob::start($event->registration);
        }
    }
}
