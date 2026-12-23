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
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * pending → active (agent `account_officer` ou `super_admin`), après le paiement si la demande est payante. L'agent saisit
 * le numéro (format [à fournir], jamais calculé) et l'échéance, proposée si la durée de validité est connue. Le QR code
 * est créé ici ; le PDF est préparé ensuite, en file.
 */
class IssueShipperCard
{
    use LocksShipperCard;
    use SettlesShipperCard;

    /**
     * Champs du formulaire d'émission.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(ShipperCard $card): array
    {
        return [
            'number' => ['required', 'string', 'max:50', Rule::unique('shipper_cards', 'number')->ignore($card->getKey())],
            'expires_on' => CardValidity::expiryRules($card),
        ];
    }

    /** @param  string|null  $expiresOn  AAAA-MM-JJ, heure d'Abidjan ; null : échéance proposée */
    public function handle(ShipperCard $card, User $agent, ?string $number, ?string $expiresOn = null): ShipperCard
    {
        return DB::transaction(function () use ($card, $agent, $number, $expiresOn) {
            $this->lockAs($agent, 'issue', $card);

            if ($card->status !== ShipperCardStatus::Pending) {
                throw new InvalidTransition($card, $card->status, ShipperCardStatus::Active);
            }

            $this->ensurePaid($card);
            $number = Str::squish((string) $number);
            Validator::make(['number' => $number, 'expires_on' => $expiresOn], self::rules($card))->validate();
            $expiresAt = $this->expiry($card, $expiresOn);

            $card->transitionTo(ShipperCardStatus::Active, $agent, attributes: [
                'number' => $number,
                'issued_at' => now(),
                'expires_at' => $expiresAt,
                'qr_token' => Str::random(40),
                ...self::CLOSED_REQUEST,
            ]);
            $card->logActivity('shipper_card.issued', ['number' => $number, 'expires_at' => $expiresAt->toDateString()], $agent);
            $this->settle($card, $agent);
            ShipperCardChanged::dispatch($card, ShipperCardChanged::ISSUED);

            return $card;
        });
    }
}
