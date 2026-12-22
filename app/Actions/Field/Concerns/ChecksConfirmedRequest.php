<?php

namespace App\Actions\Field\Concerns;

use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Exceptions\ActionRefused;
use App\Models\FieldRequest;

trait ChecksConfirmedRequest
{
    /** Prestation (lots, mission, entrée au parc) d'une demande du bon type et confirmée. */
    private function ensureConfirmed(FieldRequest $request, FieldRequestType $type): void
    {
        if ($request->type !== $type) {
            throw ActionRefused::because('field_request.wrong_type', ['type' => $request->type->label()]);
        }

        if ($request->status !== FieldRequestStatus::Confirmed) {
            throw ActionRefused::because('field_request.not_confirmed', ['status' => $request->status->label()]);
        }
    }
}
