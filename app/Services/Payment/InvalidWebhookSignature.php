<?php

namespace App\Services\Payment;

use App\Exceptions\PortailException;

class InvalidWebhookSignature extends PortailException
{
    public function __construct()
    {
        parent::__construct(401, 'payment.invalid_signature', __('domain.payment_invalid_signature'));
    }
}
