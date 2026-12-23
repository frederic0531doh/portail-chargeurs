<?php

namespace App\Http\Requests\Admin;

use App\Actions\Payment\RecordPaymentRefund;
use Illuminate\Foundation\Http\FormRequest;

/** Remboursement fait hors ligne : motif et référence du virement (RecordPaymentRefund). Droits : l'action. */
class RefundPaymentRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return RecordPaymentRefund::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['reason' => 'motif', 'transfer_reference' => 'référence du virement'];
    }
}
