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
 * pending → refused (agent `account_officer` ou `super_admin`), avec un motif communiqué au chargeur (`refusal_reason`
 * et commentaire de l'historique ; jamais dans le journal). Interdit si la demande est payée. La structure peut ensuite
 * faire une nouvelle demande (RequestShipperCard), sur la même ligne.
 */
class RefuseShipperCardRequest
{
    use ClosesShipperCardRequest;
    use LocksShipperCard;

    /**
     * Champ du formulaire de refus.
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
            $this->lockAs($agent, 'refuse', $card);

            if ($card->status !== ShipperCardStatus::Pending) {
                throw new InvalidTransition($card, $card->status, ShipperCardStatus::Refused);
            }

            $reason = trim((string) $reason);
            Validator::make(['reason' => $reason], self::rules())->validate();
            $this->ensureUnpaid($card);
            $this->cancelPendingPayments($card, $agent);

            $card->transitionTo(ShipperCardStatus::Refused, $agent, $reason, ['requested_at' => null, 'refusal_reason' => $reason]);
            ShipperCardChanged::dispatch($card, ShipperCardChanged::REFUSED, $reason);

            return $card;
        });
    }
}
