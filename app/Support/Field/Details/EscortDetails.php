<?php

namespace App\Support\Field\Details;

use App\Support\Field\FieldRequestFields;

/** Escorte : trajet, nombre de véhicules, marchandise, convoi ou DUT associé. */
final class EscortDetails implements FieldDetails
{
    public function rules(): array
    {
        return [
            'from' => ['string', 'max:255'],
            'to' => ['string', 'max:255'],
            'vehicles_count' => ['integer', 'min:1', 'max:'.FieldRequestFields::MAX_COUNT],
            'goods' => ['string', 'max:255'],
            'convoy_uuid' => ['uuid'],
            'dut_uuid' => ['uuid'],
        ];
    }

    public function required(): array
    {
        return ['from', 'to', 'vehicles_count'];
    }
}
