<?php

namespace App\Actions\ShipperCard;

use App\Enums\ShipperCardStatus;
use App\Events\ShipperCardChanged;
use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\ShipperCard;
use App\Models\User;
use App\Support\ShipperCard\CardValidity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Première demande de carte (chargeur titulaire ou gestionnaire, structure vérifiée) : carte `pending`, au tarif du
 * moment (null : rien à payer en ligne). Une seule carte par structure ; après un refus, la même ligne repasse de
 * `refused` à `pending`.
 */
class RequestShipperCard
{
    public function handle(Organization $organization, User $user): ShipperCard
    {
        return DB::transaction(function () use ($organization, $user) {
            $organization = Organization::query()->lockForUpdate()->findOrFail($organization->getKey());
            Gate::forUser($user->fresh())->authorize('create', [ShipperCard::class, $organization]);
            $card = $organization->shipperCards()->lockForUpdate()->first();

            if ($card !== null && ! $card->isRefused()) {
                throw ActionRefused::because('shipper_card.already_exists');
            }

            $request = ['requested_at' => now(), 'amount_xof' => CardValidity::fee()];

            if ($card === null) {
                $card = new ShipperCard;
                $card->forceFill(['organization_id' => $organization->getKey(), ...$request])->save();
            } else {
                $card->transitionTo(ShipperCardStatus::Pending, $user, attributes: [...$request, 'refusal_reason' => null]);
            }

            $card->logActivity('shipper_card.requested', ['amount_xof' => $card->amount_xof], $user);
            ShipperCardChanged::dispatch($card, ShipperCardChanged::REQUESTED);

            return $card->refresh();
        });
    }
}
