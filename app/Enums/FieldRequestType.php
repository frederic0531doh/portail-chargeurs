<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum FieldRequestType: string
{
    use HasLabel;

    case Parking = 'parking';
    case BondedWarehouse = 'bonded_warehouse';
    case Transit = 'transit';
    case Escort = 'escort';

    public function referencePrefix(): string
    {
        return match ($this) {
            self::Parking => 'PARC',
            self::BondedWarehouse => 'ERD',
            self::Transit => 'TRS',
            self::Escort => 'ESC',
        };
    }

    /** Segment des adresses de l'espace chargeur (`/espace/terrain/{segment}`, docs/portail/ecrans.md). */
    public function segment(): string
    {
        return match ($this) {
            self::Parking => 'parcs',
            self::BondedWarehouse => 'entrepot',
            self::Transit => 'transit',
            self::Escort => 'escorte',
        };
    }
}
