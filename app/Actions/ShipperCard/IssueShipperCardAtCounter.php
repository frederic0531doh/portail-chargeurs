<?php

namespace App\Actions\ShipperCard;

use App\Actions\ShipperCard\Concerns\SettlesShipperCard;
use App\Enums\ShipperCardStatus;
use App\Events\ShipperCardChanged;
use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\ShipperCard;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Carte créée et émise par l'agent (`account_officer` ou `super_admin`) pour une structure venue au guichet, sans demande
 * en ligne : structure vérifiée, sans carte (ou dont la demande a été refusée : même ligne, `refused → active`). Numéro
 * et échéance saisis comme à l'émission ; rien à payer en ligne (règlement au guichet [à fournir]). Journal
 * `shipper_card.issued` avec `via` = `counter`.
 */
class IssueShipperCardAtCounter
{
    use SettlesShipperCard;

    /**
     * Champs du formulaire, pour la carte existante (refusée) ou une carte neuve.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(Organization $organization): array
    {
        return IssueShipperCard::rules($organization->shipperCards()->first() ?? new ShipperCard);
    }

    /** @param  string|null  $expiresOn  AAAA-MM-JJ, heure d'Abidjan ; null : échéance proposée */
    public function handle(Organization $organization, User $agent, ?string $number, ?string $expiresOn = null): ShipperCard
    {
        return DB::transaction(function () use ($organization, $agent, $number, $expiresOn) {
            // Même verrou que RequestShipperCard : une demande en ligne simultanée ne crée pas une seconde carte.
            $organization = Organization::query()->lockForUpdate()->findOrFail($organization->getKey());
            Gate::forUser($agent->fresh())->authorize('issueAtCounter', [ShipperCard::class, $organization]);

            if (! $organization->isVerified()) {
                throw ActionRefused::because('shipper_card.organization_not_verified');
            }

            $card = $organization->shipperCards()->lockForUpdate()->first();

            if ($card !== null && ! $card->isRefused()) {
                throw ActionRefused::because('shipper_card.already_exists');
            }

            $number = Str::squish((string) $number);
            Validator::make(['number' => $number, 'expires_on' => $expiresOn], IssueShipperCard::rules($card ?? new ShipperCard))->validate();

            if ($card === null) {
                $card = new ShipperCard;
                $card->forceFill(['organization_id' => $organization->getKey()])->save();
            }

            $expiresAt = $this->expiry($card, $expiresOn);
            $card->transitionTo(ShipperCardStatus::Active, $agent, attributes: [
                'number' => $number,
                'issued_at' => now(),
                'expires_at' => $expiresAt,
                'qr_token' => Str::random(40),
                'amount_xof' => null,
                ...self::CLOSED_REQUEST,
            ]);
            $card->logActivity('shipper_card.issued', ['number' => $number, 'expires_at' => $expiresAt->toDateString(), 'via' => 'counter'], $agent);
            $this->settle($card, $agent);
            ShipperCardChanged::dispatch($card, ShipperCardChanged::ISSUED);

            return $card;
        });
    }
}
