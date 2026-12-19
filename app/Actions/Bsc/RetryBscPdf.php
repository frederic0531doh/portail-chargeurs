<?php

namespace App\Actions\Bsc;

use App\Enums\BscStatus;
use App\Exceptions\ActionRefused;
use App\Jobs\Bsc\GenerateBscPdfJob;
use App\Models\BscRequest;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Un agent relance la préparation du PDF, si elle a échoué ou si le fichier a disparu. */
class RetryBscPdf
{
    public function handle(BscRequest $bsc, User $agent): void
    {
        Gate::forUser($agent)->authorize('retryDelivery', $bsc);

        if ($bsc->refresh()->status !== BscStatus::Validated) {
            throw ActionRefused::because('bsc.not_validated');
        }

        GenerateBscPdfJob::start($bsc);
    }
}
