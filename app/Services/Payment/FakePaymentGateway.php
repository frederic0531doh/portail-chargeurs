<?php

namespace App\Services\Payment;

use App\Enums\PaymentStatus;
use App\Exceptions\ConnectorUnavailable;
use App\Models\Payment;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Développement et tests : aucun argent ne circule. La page de paiement est une adresse volontairement inexistante ;
 * `php artisan portail:simulate-payment` envoie la confirmation à la place du prestataire.
 */
class FakePaymentGateway implements PaymentGateway
{
    public const NAME = 'fake';

    public const SIGNATURE_HEADER = 'X-Fake-Signature';

    private const TOLERANCE_SECONDS = 300;

    public bool $down = false;

    public function __construct()
    {
        ConnectorUnavailable::ifProduction('payment');
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function createCheckout(Payment $payment): Checkout
    {
        ConnectorUnavailable::ifProduction('payment');

        if ($this->down) {
            throw new RuntimeException('Prestataire simulé en panne.');
        }

        return new Checkout('FAKE-'.$payment->uuid, 'https://paiement-simule.invalid/'.$payment->uuid);
    }

    public function readWebhook(Request $request): PaymentEvent
    {
        ConnectorUnavailable::ifProduction('payment');

        [$time, $signature] = array_pad(explode('.', (string) $request->header(self::SIGNATURE_HEADER), 2), 2, '');
        $valid = ctype_digit($time) && abs(now()->getTimestamp() - (int) $time) <= self::TOLERANCE_SECONDS
            && hash_equals(self::sign($request->getContent(), (int) $time), $time.'.'.$signature);

        if (! $valid) {
            throw new InvalidWebhookSignature;
        }

        $data = $request->validate([
            'reference' => ['required', 'string'],
            'status' => ['required', 'in:paid,failed'],
            'amount_xof' => ['required', 'integer'],
        ]);

        return new PaymentEvent($data['reference'], PaymentStatus::from($data['status']), (int) $data['amount_xof']);
    }

    /** En-tête de signature : `{horodatage}.{HMAC du contenu}`. La clé dérive d'APP_KEY : aucun secret à gérer. */
    public static function sign(string $content, ?int $time = null): string
    {
        $time ??= now()->getTimestamp();

        return $time.'.'.hash_hmac('sha256', $time.'.'.$content, hash_hmac('sha256', 'fake-payment-webhook', config('app.key')));
    }
}
