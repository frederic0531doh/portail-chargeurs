<?php

namespace App\Console\Commands;

use App\Actions\Payment\RecordPaymentEvent;
use App\Exceptions\PortailException;
use App\Models\Payment;
use App\Services\Payment\FakePaymentGateway;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

/** Remplace le prestataire en développement : envoie un résultat signé, par le même chemin que le webhook. */
class SimulatePayment extends Command
{
    protected $signature = 'portail:simulate-payment {payment : UUID du paiement} {--failed : paiement échoué}';

    protected $description = 'Développement seulement : confirme, ou fait échouer, un paiement simulé.';

    public function handle(RecordPaymentEvent $record): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Commande refusée : environnement local uniquement.');

            return self::FAILURE;
        }

        $payment = Payment::query()->where(['uuid' => $this->argument('payment'), 'provider' => FakePaymentGateway::NAME])->first();

        if (! $payment) {
            $this->error('Aucun paiement simulé n’a cet identifiant.');

            return self::FAILURE;
        }

        $content = json_encode([
            'reference' => $payment->provider_reference,
            'status' => $this->option('failed') ? 'failed' : 'paid',
            'amount_xof' => $payment->amount_xof,
        ]);
        $request = Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: $content);
        $request->headers->set(FakePaymentGateway::SIGNATURE_HEADER, FakePaymentGateway::sign($content));

        try {
            $payment = $record->handle(FakePaymentGateway::NAME, (new FakePaymentGateway)->readWebhook($request));
        } catch (PortailException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Paiement : '.$payment->status->label().'.');

        return self::SUCCESS;
    }
}
