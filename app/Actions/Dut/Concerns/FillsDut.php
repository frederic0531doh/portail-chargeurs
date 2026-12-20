<?php

namespace App\Actions\Dut\Concerns;

use App\Models\DutDocument;
use App\Models\Organization;
use App\Support\Dut\DutFields;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

trait FillsDut
{
    /**
     * Seuls les champs présents changent ; ceux que le chargeur ne remplit pas (statut, convoi…) sont ignorés.
     *
     * @param  array<string, mixed>  $data
     */
    private function fill(DutDocument $dut, Organization $organization, array $data): DutDocument
    {
        $data = Validator::make(DutFields::normalize($data), DutFields::rules())->validate();
        $dut->fill(DutFields::attributes($data));

        if (array_key_exists('bsc_uuid', $data)) {
            $dut->bscRequest()->associate($data['bsc_uuid'] === null ? null
                : DutFields::linkableBsc($organization)->where('uuid', $data['bsc_uuid'])->first()
                    ?? throw ValidationException::withMessages(['bsc_uuid' => __('domain.dut_bsc_invalid')]));
        }

        return $dut;
    }
}
