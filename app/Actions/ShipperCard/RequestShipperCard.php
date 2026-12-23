<?php

namespace App\Actions\ShipperCard;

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
 * moment (null : rien à payer en ligne). Une seule carte par structure.
 */
class RequestShipperCard
{
    public function handle(Organization $organization, User $user): ShipperCard
    {
        return DB::transaction(function () use ($organization, $user) {
            $organization = Organization::query()->lockForUpdate()->findOrFail($organization->getKey());
            Gate::forUser($user->fresh())->authorize('create', [ShipperCard::class, $organization]);

            if ($organization->shipperCards()->exists()) {
                throw ActionRefused::because('shipper_card.already_exists');
            }

            $card = new ShipperCard;
            $card->forceFill(['organization_id' => $organization->getKey(), 'requested_at' => now(), 'amount_xof' => CardValidity::fee()])->save();
            $card->logActivity('shipper_card.requested', ['amount_xof' => $card->amount_xof], $user);
            ShipperCardChanged::dispatch($card, ShipperCardChanged::REQUESTED);

            return $card->refresh();
        });
    }
}
