<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** Durée prévue d'un stockage en entrepôt réel sous douane (liste de la maquette, à confirmer par l'OIC). */
enum WarehouseDuration: string
{
    use HasLabel;

    case OneMonth = 'one_month';
    case ThreeMonths = 'three_months';
    case SixMonths = 'six_months';
    case OverSixMonths = 'over_six_months';
}
