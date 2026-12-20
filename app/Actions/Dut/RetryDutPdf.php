<?php

namespace App\Actions\Dut;

use App\Exceptions\ActionRefused;
use App\Jobs\Dut\GenerateDutPdfJob;
use App\Models\DutDocument;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Un agent relance la préparation du PDF, si elle a échoué ou si le fichier a disparu. */
class RetryDutPdf
{
    public function handle(DutDocument $dut, User $agent): void
    {
        Gate::forUser($agent)->authorize('retryPdf', $dut);

        if (! $dut->refresh()->hasPdf()) {
            throw ActionRefused::because('dut.not_issued');
        }

        GenerateDutPdfJob::start($dut);
    }
}
