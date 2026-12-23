<?php

namespace App\Support\Admin;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\ShipperCard;
use Illuminate\Support\Collection;

/**
 * Paiement de la demande en cours d'une carte, affiché par <x-admin.status-badge>. Sans tarif au moment de la demande
 * (`amount_xof` nul, cas actuel : tarif [à fournir]), rien n'est payé en ligne et l'OIC conclut directement.
 */
enum CardPaymentState: string
{
    case Paid = 'payee';
    case Due = 'a-payer';
    case Offline = 'sans-paiement';

    public static function of(ShipperCard $card, ?bool $paid = null): ?self
    {
        if (! $card->hasOpenRequest()) {
            return null;
        }

        return match (true) {
            $card->amountDue() === null => self::Offline,
            $paid ?? $card->hasConfirmedPayment() => self::Paid,
            default => self::Due,
        };
    }

    /**
     * États de plusieurs cartes, en une requête sur les paiements.
     *
     * @param  iterable<ShipperCard>  $cards
     * @return array<int, self|null> id de la carte => état
     */
    public static function forMany(iterable $cards): array
    {
        $cards = Collection::make($cards);
        $keys = $cards->filter(fn (ShipperCard $card) => $card->amountDue() !== null)->map->paidKey();
        $paid = $keys->isEmpty() ? collect() : Payment::query()->whereIn('paid_key', $keys->values())
            ->where('status', PaymentStatus::Paid)->pluck('paid_key')->flip();

        return $cards->mapWithKeys(fn (ShipperCard $card) => [$card->id => self::of($card, $paid->has($card->paidKey()))])->all();
    }

    public function label(): string
    {
        return match ($this) {
            self::Paid => 'Payée',
            self::Due => 'À payer',
            self::Offline => 'Sans paiement en ligne',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Paid => 'ok',
            self::Due => 'wait',
            self::Offline => 'neutral',
        };
    }
}
