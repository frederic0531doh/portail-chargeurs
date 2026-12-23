<?php

namespace App\Models\Concerns;

use App\Enums\PaymentStatus;

/** Dossier payé une seule fois dans sa vie (BSC, demande de terrain) : contrat App\Models\Contracts\Payable. */
trait PaidOnce
{
    public function paidKey(): string
    {
        return $this->getMorphClass().':'.$this->getKey();
    }

    public function hasConfirmedPayment(): bool
    {
        return $this->payments()->where('status', PaymentStatus::Paid)->exists();
    }
}
