<?php

namespace Database\Factories;

use App\Enums\BscDocumentKind;
use App\Models\BscDocument;
use App\Models\BscRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BscDocument> */
class BscDocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'bsc_request_id' => BscRequest::factory(),
            'kind' => BscDocumentKind::CommercialInvoice,
            'path' => 'bsc/'.fake()->uuid().'.pdf',
            'original_name' => 'facture.pdf',
        ];
    }
}
