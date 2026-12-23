<?php

namespace App\Support\Admin;

use App\Models\BscRequest;
use App\Models\Convoy;
use App\Models\DutDocument;
use App\Models\FieldRequest;
use App\Models\FreightCapacity;
use App\Models\FreightOffer;
use App\Models\ShipperCard;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Model;

/** Fiche d'un dossier dans l'administration, ou null tant que son module n'est pas livré. */
final class RecordUrl
{
    public static function for(Model $record): ?string
    {
        return match (true) {
            $record instanceof BscRequest => route('admin.bsc.show', $record),
            $record instanceof DutDocument => route('admin.dut.show', $record),
            $record instanceof FreightOffer => route('admin.freight.show', $record),
            $record instanceof FreightCapacity => route('admin.freight.capacities.show', $record),
            $record instanceof Convoy => route('admin.convoys.show', $record),
            $record instanceof FieldRequest => route('admin.field.show', $record),
            $record instanceof ShipperCard => route('admin.cards.show', $record),
            $record instanceof Ticket => route('admin.tickets.show', $record),
            default => null,
        };
    }
}
