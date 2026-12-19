<?php

namespace App\Actions\Payment;

use App\Enums\PaymentStatus;
use App\Exceptions\ActionRefused;
use App\Models\Payment;
use App\Support\Files\PrivateFile;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/** Reçu PDF d'un paiement confirmé (modèle provisoire). Sans effet si le fichier existe déjà. */
class GeneratePaymentReceipt
{
    public function handle(Payment $payment): Payment
    {
        $payment->refresh()->load('organization', 'payable');

        if ($payment->status !== PaymentStatus::Paid) {
            throw ActionRefused::because('payment.not_paid');
        }

        if (PrivateFile::exists($payment->receipt_path)) {
            return $payment;
        }

        $path = "payments/{$payment->uuid}/recu.pdf";
        Storage::disk('private')->put($path, Pdf::loadView('pdf.receipt', ['payment' => $payment])->setOption('isFontSubsettingEnabled', true)->output());
        $payment->forceFill(['receipt_path' => $path])->save();

        return $payment;
    }
}
