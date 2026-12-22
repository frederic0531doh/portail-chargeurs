<?php

namespace App\Events;

use App\Enums\FieldRequestStatus;
use App\Models\FieldRequest;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Une seule fois par changement de statut d'une demande de terrain, après l'enregistrement. */
class FieldRequestStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public readonly FieldRequestStatus $status;

    /** @param  string|null  $reason  motif d'un refus */
    public function __construct(public readonly FieldRequest $request, public readonly ?string $reason = null)
    {
        $this->status = $request->status;
    }
}
