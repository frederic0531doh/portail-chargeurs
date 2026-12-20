<?php

namespace App\Http\Requests\Api\V1\Dut;

use App\Actions\Dut\CreateDutDraft;

class StoreDutRequest extends UpdateDutRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CreateDutDraft::rules();
    }
}
