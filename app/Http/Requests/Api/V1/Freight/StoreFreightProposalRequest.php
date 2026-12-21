<?php

namespace App\Http\Requests\Api\V1\Freight;

use App\Actions\Freight\SubmitFreightProposal;
use Illuminate\Foundation\Http\FormRequest;

class StoreFreightProposalRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return SubmitFreightProposal::rules();
    }
}
