<?php

namespace App\Actions\ShipperCard;

use App\Enums\ShipperCardStatus;
use App\Models\ShipperCard;
use App\Notifications\ShipperCard\ShipperCardRenewalDue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Tâche planifiée : rappels J-60, J-30 et J-7 aux titulaires actifs. Un seul rappel par seuil (`reminder_days`) ; un
 * seuil manqué est rattrapé au passage suivant. Aucun rappel quand un renouvellement est déjà demandé.
 */
class RemindShipperCardRenewals
{
    /** @return int rappels envoyés (cartes) */
    public function handle(): int
    {
        $thresholds = collect(config('portail.shipper_cards.reminder_days'))->map(fn ($days) => (int) $days)->sort()->values();
        $limit = now(config('portail.timezone'))->startOfDay()->addDays($thresholds->max() + 1)->utc();
        $sent = 0;

        ShipperCard::query()->whereIn('status', [ShipperCardStatus::Active, ShipperCardStatus::Expiring])
            ->whereNull('requested_at')->where('expires_at', '>', now())->where('expires_at', '<', $limit)
            ->lazyById()->each(function (ShipperCard $card) use ($thresholds, &$sent) {
                $days = $card->daysLeft();
                $due = $thresholds->first(fn (int $threshold) => $days <= $threshold);

                if ($due === null || ($card->reminder_days !== null && $card->reminder_days <= $due)) {
                    return;
                }

                // Écriture conditionnelle : deux passages simultanés n'envoient qu'un rappel.
                $claimed = DB::transaction(fn () => ShipperCard::query()->whereKey($card->getKey())->whereNull('requested_at')
                    ->where(fn ($query) => $query->whereNull('reminder_days')->orWhere('reminder_days', '>', $due))
                    ->update(['reminder_days' => $due]));

                if ($claimed === 0) {
                    return;
                }

                $card->logActivity('shipper_card.reminder_sent', ['days' => $due]);
                $owners = $card->organization->owners()->where('is_active', true)->get();
                Notification::send($owners, new ShipperCardRenewalDue($card->withoutRelations(), $due, $days));
                $sent++;
            });

        return $sent;
    }
}
