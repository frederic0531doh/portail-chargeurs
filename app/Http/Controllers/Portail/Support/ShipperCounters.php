<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\FieldRequestType;
use App\Support\Shipper\Counters;
use Illuminate\Support\Collection;

/** Compteurs du domaine (App\Support\Shipper\Counters), rangés par entrée du menu latéral. */
class ShipperCounters extends Counters
{
    /** Entrée du menu latéral de chaque service de terrain. */
    public static function menuKey(FieldRequestType $type): string
    {
        return match ($type) {
            FieldRequestType::Parking => 'parc',
            FieldRequestType::BondedWarehouse => 'erd',
            FieldRequestType::Transit => 'transit',
            FieldRequestType::Escort => 'esc',
        };
    }

    /** @return array<string, int> entrée du menu => dossiers en cours */
    public function menu(): array
    {
        $field = $this->fieldPending()->groupBy(fn (array $row) => self::menuKey($row['type']))
            ->map(fn (Collection $rows) => $rows->sum('total'));

        return ['bsc' => $this->bscPending(), 'geo' => $this->convoysActive(), ...$field];
    }
}
