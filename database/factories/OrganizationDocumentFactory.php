<?php

namespace Database\Factories;

use App\Enums\OrganizationDocumentKind;
use App\Models\Organization;
use App\Models\OrganizationDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OrganizationDocument> */
class OrganizationDocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'kind' => OrganizationDocumentKind::Ncc,
            'path' => 'organizations/'.fake()->uuid().'.pdf',
            'original_name' => 'piece.pdf',
        ];
    }
}
