<?php

namespace App\Http\Requests\Api\V1\Bsc;

use App\Actions\Bsc\AddBscDocument;
use Illuminate\Foundation\Http\FormRequest;

class StoreBscDocumentRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return AddBscDocument::rules();
    }
}
