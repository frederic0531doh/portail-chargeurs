<?php

namespace App\Http\Requests\Api\V1\Bsc;

use App\Actions\Bsc\CreateBscDraft;

class StoreBscRequest extends UpdateBscRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CreateBscDraft::rules();
    }
}
