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
}
