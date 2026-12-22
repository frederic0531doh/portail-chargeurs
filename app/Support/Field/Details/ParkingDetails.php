<?php

namespace App\Support\Field\Details;

use App\Support\Field\FieldRequestFields;

/** Réservation d'une place de parc : parc, nombre de camions, immatriculations, DUT associé. */
final class ParkingDetails implements FieldDetails
{
    public function rules(): array
    {
        return [
            'parking_uuid' => ['uuid'],
            'trucks_count' => ['integer', 'min:1', 'max:'.FieldRequestFields::MAX_COUNT],
            'plates' => ['array', 'max:'.FieldRequestFields::MAX_COUNT],
            'plates.*' => [...FieldRequestFields::plateRules(), 'distinct'],
            'dut_uuid' => ['uuid'],
        ];
    }

    public function required(): array
    {
        return ['parking_uuid', 'trucks_count'];
    }
}
