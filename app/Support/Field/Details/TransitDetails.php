<?php

namespace App\Support\Field\Details;

use App\Support\Field\FieldRequestFields;

/** Transit sous régime IM 7 : déclaration, lieu de départ, entrepôt de destination, conteneurs, BSC associé. */
final class TransitDetails implements FieldDetails
{
    public function rules(): array
    {
        return [
            'declaration_number' => ['string', 'max:50'],
            'from_location' => ['string', 'max:255'],
            'to_warehouse' => ['string', 'max:255'],
            'containers_count' => ['integer', 'min:1', 'max:'.FieldRequestFields::MAX_COUNT],
            'bsc_uuid' => ['uuid'],
        ];
    }

    public function required(): array
    {
        return ['declaration_number', 'from_location', 'to_warehouse'];
    }
}
