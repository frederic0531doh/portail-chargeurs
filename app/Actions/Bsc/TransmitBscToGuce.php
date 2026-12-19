<?php

namespace App\Actions\Bsc;

use App\Enums\BscStatus;
use App\Enums\GuceStatus;
use App\Models\BscRequest;
use App\Services\Guce\GuceClient;

/**
 * Présente un BSC validé au GUCE (file d'attente). N'agit que sur une transmission en attente : un travail rejoué
 * n'envoie pas deux fois. Une panne remonte en exception, pour la reprise ; elle ne touche pas au statut du BSC.
 */
class TransmitBscToGuce
{
    public function handle(BscRequest $bsc): void
    {
        $bsc->refresh();

        if ($bsc->status !== BscStatus::Validated || $bsc->guce_status !== GuceStatus::Pending) {
            return;
        }

        // Résolu ici : sans connecteur en production, c'est cette transmission qui échoue.
        $receipt = app(GuceClient::class)->transmit($bsc);
        $status = $receipt->simulated ? GuceStatus::Simulated : GuceStatus::Sent;

        $bsc->forceFill([
            'guce_status' => $status,
            'guce_reference' => $receipt->simulated ? null : $receipt->reference,
            'guce_sent_at' => $receipt->simulated ? null : now(),
        ])->save();
        $bsc->logActivity('bsc_request.guce_'.$status->value);
    }

    /** Après la dernière tentative. */
    public function failed(BscRequest $bsc): void
    {
        $updated = BscRequest::query()->whereKey($bsc->getKey())->where('guce_status', GuceStatus::Pending)
            ->update(['guce_status' => GuceStatus::Failed]);

        if ($updated === 1) {
            $bsc->logActivity('bsc_request.guce_failed');
        }
    }
}
