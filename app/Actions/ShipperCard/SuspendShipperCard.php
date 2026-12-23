<?php

namespace App\Actions\ShipperCard;

use App\Actions\ShipperCard\Concerns\ClosesShipperCardRequest;
use App\Actions\ShipperCard\Concerns\LocksShipperCard;
use App\Enums\ShipperCardStatus;
use App\Events\ShipperCardChanged;
use App\Exceptions\InvalidTransition;
use App\Models\ShipperCard;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * active ou expiring → suspended (agent), avec un motif communiqué au chargeur (`suspension_reason`, et commentaire de
 * l'historique ; jamais dans le journal). Un renouvellement demandé non payé est clos ; payé, il reste ouvert et se
 * conclut après la réactivation.
 */
class SuspendShipperCard
{
    use ClosesShipperCardRequest;
    use LocksShipperCard;

    /**
     * Champ du formulaire de suspension.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return self::REASON_RULES;
    }

    public function handle(ShipperCard $card, User $agent, ?string $reason): ShipperCard
    {
        return DB::transaction(function () use ($card, $agent, $reason) {
            $this->lockAs($agent, 'suspend', $card);
            $reason = trim((string) $reason);
            Validator::make(['reason' => $reason], self::rules())->validate();

            if (! $card->status->canTransitionTo(ShipperCardStatus::Suspended)) {
                throw new InvalidTransition($card, $card->status, ShipperCardStatus::Suspended);
            }

            $closeRequest = $card->hasOpenRequest() && ! $card->hasConfirmedPayment();

            if ($closeRequest) {
                $this->cancelPendingPayments($card, $agent);
            }

            $card->transitionTo(ShipperCardStatus::Suspended, $agent, $reason, [
                'suspension_reason' => $reason,
                ...($closeRequest ? ['requested_at' => null, 'refusal_reason' => null] : []),
            ]);

            if ($closeRequest) {
                $card->logActivity('shipper_card.renewal_closed', ['cause' => 'suspended'], $agent);
            }

            ShipperCardChanged::dispatch($card, ShipperCardChanged::SUSPENDED, $reason, $closeRequest);

            return $card;
        });
    }
}
