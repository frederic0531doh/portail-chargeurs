<?php

namespace App\Support\Field\Details;

use App\Enums\WarehouseDuration;
use App\Support\Field\FieldRequestFields;
use Illuminate\Validation\Rule;

/** Stockage en entrepôt réel sous douane : marchandise, poids, volume, durée prévue, BSC associé. */
final class BondedWarehouseDetails implements FieldDetails
{
    public function rules(): array
    {
        return [
            'goods' => ['string', 'max:255'],
            'weight_t' => FieldRequestFields::measureRules(),
            'volume_m3' => FieldRequestFields::measureRules(),
            'duration' => [Rule::enum(WarehouseDuration::class)],
            'bsc_uuid' => ['uuid'],
        ];
    }

    public function required(): array
    {
        return ['goods', 'duration'];
    }
}
