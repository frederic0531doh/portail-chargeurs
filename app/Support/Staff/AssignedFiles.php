<?php

namespace App\Support\Staff;

use App\Actions\Bsc\AssignBscRequest;
use App\Enums\FieldRequestStatus;
use App\Enums\TicketStatus;
use App\Models\BscRequest;
use App\Models\FieldRequest;
use App\Models\Ticket;
use App\Models\User;

/** Dossiers ouverts confiés à un agent, à réattribuer avant ou après sa désactivation. */
final class AssignedFiles
{
    /** @return array{bsc: int, field: int, tickets: int} */
    public static function count(User $agent): array
    {
        $key = $agent->getKey();

        return [
            'bsc' => BscRequest::query()->where('assigned_to', $key)->whereIn('status', AssignBscRequest::OPEN)->count(),
            'field' => FieldRequest::query()->where('assigned_to', $key)
                ->whereIn('status', [FieldRequestStatus::Submitted, FieldRequestStatus::InReview, FieldRequestStatus::Confirmed])->count(),
            'tickets' => Ticket::query()->where('assigned_to', $key)
                ->whereIn('status', [TicketStatus::Received, TicketStatus::InProgress])->count(),
        ];
    }
}
