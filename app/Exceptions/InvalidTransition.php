<?php

namespace App\Exceptions;

use App\Enums\Contracts\Status;
use Illuminate\Database\Eloquent\Model;

/** Changement de statut interdit : 409 dans l'API, message flash `error` sur le web. */
class InvalidTransition extends PortailException
{
    private const MODULES = [
        'organization_document' => 'organization',
        'bsc_request' => 'bsc',
        'bsc_document' => 'bsc',
        'dut_document' => 'dut',
        'freight_offer' => 'freight',
        'freight_proposal' => 'freight',
        'freight_capacity' => 'freight',
        'escort_mission' => 'field_request',
    ];

    public function __construct(Model $subject, public readonly Status $from, public readonly Status $to)
    {
        $type = $subject->getMorphClass();

        parent::__construct(409, (self::MODULES[$type] ?? $type).'.invalid_transition', __('domain.invalid_transition', [
            'from' => $from->label(),
            'to' => $to->label(),
        ]));
    }
}
