<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Payment\RecordPaymentEvent;
use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    /**
     * Résultat envoyé par le prestataire de paiement. Signature vérifiée ; un envoi rejoué n'a aucun effet.
     *
     * @unauthenticated
     */
    public function __invoke(Request $request, string $provider, PaymentGateway $gateway, RecordPaymentEvent $record): JsonResponse
    {
        abort_unless($provider === $gateway->name(), 404);
        $payment = $record->handle($provider, $gateway->readWebhook($request));

        return response()->json(['data' => ['status' => $payment->status->value]]);
    }
}
