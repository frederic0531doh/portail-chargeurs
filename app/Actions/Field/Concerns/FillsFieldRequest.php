<?php

namespace App\Actions\Field\Concerns;

use App\Models\FieldRequest;
use App\Models\Organization;
use App\Support\Field\FieldRequestFields;
use Illuminate\Support\Facades\Validator;

trait FillsFieldRequest
{
    /**
     * Seuls les champs présents changent ; ceux que le chargeur ne remplit pas (statut, montant, agent…) sont ignorés.
     *
     * @param  array<string, mixed>  $data
     */
    private function fill(FieldRequest $request, Organization $organization, array $data): FieldRequest
    {
        $data = Validator::make(FieldRequestFields::normalize($data, $request->type), FieldRequestFields::rules($request->type))->validate();

        return FieldRequestFields::apply($request, $organization, $data);
    }
}
