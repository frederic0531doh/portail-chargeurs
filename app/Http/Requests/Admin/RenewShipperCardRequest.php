<?php

namespace App\Http\Requests\Admin;

use App\Actions\ShipperCard\RenewShipperCard;

/** Renouvellement d'une carte : nouvelle échéance, postérieure à l'échéance en cours et à aujourd'hui. */
class RenewShipperCardRequest extends IssueShipperCardRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return RenewShipperCard::rules($this->card());
    }
}
