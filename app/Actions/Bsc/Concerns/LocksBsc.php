<?php

namespace App\Actions\Bsc\Concerns;

use App\Enums\BscStatus;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\BscRequest;
use Illuminate\Support\Facades\Validator;

/** Chaque action relit le dossier sous verrou, dans sa transaction : de deux décisions simultanées, une seule passe. */
trait LocksBsc
{
    private function lock(BscRequest $bsc): BscRequest
    {
        $fresh = BscRequest::query()->lockForUpdate()->findOrFail($bsc->getKey());
        $bsc->setRawAttributes($fresh->getAttributes(), true);

        return $bsc->unsetRelations();
    }

    /** Pour les statuts que plusieurs actions font atteindre : seul le point de départ de cette action est admis. */
    private function ensureFrom(BscRequest $bsc, BscStatus $to, BscStatus ...$from): void
    {
        if (! in_array($bsc->status, $from, true)) {
            throw new InvalidTransition($bsc, $bsc->status, $to);
        }
    }

    private function ensureEditable(BscRequest $bsc): void
    {
        if (! $bsc->isEditable()) {
            throw ActionRefused::because('bsc.not_editable', ['status' => $bsc->status->label()]);
        }
    }

    /** Le motif est contrôlé ici aussi : il est obligatoire sur tous les canaux. */
    private function validReason(string $reason): string
    {
        return Validator::make(['reason' => trim($reason)], ['reason' => ['required', 'string', 'max:2000']])->validate()['reason'];
    }
}
