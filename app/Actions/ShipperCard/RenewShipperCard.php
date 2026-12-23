<?php

namespace App\Actions\ShipperCard;

use App\Actions\ShipperCard\Concerns\LocksShipperCard;
use App\Actions\ShipperCard\Concerns\SettlesShipperCard;
use App\Enums\ShipperCardStatus;
use App\Events\ShipperCardChanged;
use App\Exceptions\InvalidTransition;
use App\Models\ShipperCard;
use App\Models\User;
use App\Support\ShipperCard\CardValidity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * active, expiring ou expired → active (agent) : nouvelle échéance, postérieure à l'échéance en cours. Avec ou sans
 * demande du chargeur (règlement au guichet) ; une demande payante doit être payée. Numéro et QR code inchangés,
 * PDF refait.
 */
class RenewShipperCard
{
    use LocksShipperCard;
    use SettlesShipperCard;

    /**
     * Champ du formulaire de renouvellement.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(ShipperCard $card): array
    {
        return ['expires_on' => CardValidity::expiryRules($card)];
    }

    /** @param  string|null  $expiresOn  AAAA-MM-JJ, heure d'Abidjan ; null : échéance proposée */
    public function handle(ShipperCard $card, User $agent, ?string $expiresOn = null): ShipperCard
    {
        return DB::transaction(function () use ($card, $agent, $expiresOn) {
            $this->lockAs($agent, 'renew', $card);

            if (! in_array($card->status, RequestShipperCardRenewal::FROM, true)) {
                throw new InvalidTransition($card, $card->status, ShipperCardStatus::Active);
            }

            $this->ensurePaid($card);
            Validator::make(['expires_on' => $expiresOn], self::rules($card))->validate();
            $expiresAt = $this->expiry($card, $expiresOn);

            $card->transitionTo(ShipperCardStatus::Active, $agent, attributes: ['issued_at' => now(), 'expires_at' => $expiresAt, ...self::CLOSED_REQUEST]);
            $card->logActivity('shipper_card.renewed', ['expires_at' => $expiresAt->toDateString()], $agent);
            $this->settle($card, $agent);
            ShipperCardChanged::dispatch($card, ShipperCardChanged::RENEWED);

            return $card;
        });
    }
}
