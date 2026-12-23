<?php

namespace App\Actions\ShipperCard;

use App\Actions\ShipperCard\Concerns\ClosesShipperCardRequest;
use App\Actions\ShipperCard\Concerns\LocksShipperCard;
use App\Events\ShipperCardChanged;
use App\Exceptions\ActionRefused;
use App\Models\ShipperCard;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Clôture d'un renouvellement demandé (agent `account_officer` ou `super_admin`), sur une carte émise, même suspendue.
 * Statut inchangé ; motif communiqué au chargeur (`refusal_reason`, jamais dans le journal). Interdit si la demande est
 * payée. Le chargeur peut ensuite demander un nouveau renouvellement.
 */
class CloseShipperCardRenewal
{
    use ClosesShipperCardRequest;
    use LocksShipperCard;

    /**
     * Champ du formulaire de clôture.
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
            $this->lockAs($agent, 'closeRenewal', $card);

            if (! $card->isIssued() || ! $card->hasOpenRequest()) {
                throw ActionRefused::because('shipper_card.no_open_request');
            }

            $reason = trim((string) $reason);
            Validator::make(['reason' => $reason], self::rules())->validate();
            $this->ensureUnpaid($card);
            $this->cancelPendingPayments($card, $agent);

            $card->forceFill(['requested_at' => null, 'refusal_reason' => $reason])->save();
            $card->logActivity('shipper_card.renewal_closed', ['cause' => 'agent'], $agent);
            ShipperCardChanged::dispatch($card, ShipperCardChanged::RENEWAL_CLOSED, $reason);

            return $card;
        });
    }
}
