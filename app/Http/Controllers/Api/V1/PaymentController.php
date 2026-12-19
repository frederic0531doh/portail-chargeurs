<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Payment\StartPayment;
use App\Enums\PaymentStatus;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePaymentRequest;
use App\Http\Resources\V1\PaymentResource;
use App\Models\Payment;
use App\Support\Files\PrivateFile;
use App\Support\PayableTypes;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    /** Ouvre le paiement d'un dossier (201), ou reprend celui qui est en attente (200). Le montant vient du dossier. */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function store(StorePaymentRequest $request, StartPayment $start): JsonResponse
    {
        $payment = $start->handle(
            PayableTypes::find($request->validated('payable_type'), $request->validated('payable_uuid')),
            $request->user(),
            $request->header('Idempotency-Key'),
        );

        return response()->json([
            'payment' => new PaymentResource($payment->load('payable')),
            'checkout_url' => $payment->checkout_url,
        ], $payment->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Payment $payment): PaymentResource
    {
        return new PaymentResource($payment->load('payable'));
    }

    /** Adresse signée du reçu, valable 15 minutes, à appeler avec le jeton. */
    public function receipt(Payment $payment): JsonResponse
    {
        $this->ensureReceipt($payment);
        $expires = now()->addMinutes(PrivateFile::LINK_MINUTES);

        return response()->json(['data' => [
            'download_url' => url()->temporarySignedRoute('api.v1.payments.receipt.download', $expires, ['payment' => $payment->uuid]),
            'expires_at' => $expires->toIso8601String(),
        ]]);
    }

    /** Reçu PDF. Adresse fournie par `GET /payments/{payment}/receipt`. */
    public function downloadReceipt(Payment $payment): StreamedResponse
    {
        $this->ensureReceipt($payment);

        return PrivateFile::download($payment->receipt_path, 'recu-'.$payment->uuid.'.pdf');
    }

    private function ensureReceipt(Payment $payment): void
    {
        if ($payment->status !== PaymentStatus::Paid) {
            throw ActionRefused::because('payment.not_paid');
        }

        if (! PrivateFile::exists($payment->receipt_path)) {
            throw ActionRefused::because('payment.receipt_pending', retryAfter: 30);
        }
    }
}
