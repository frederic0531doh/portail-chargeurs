<?php

namespace App\Actions\Freight;

use App\Actions\Freight\Concerns\FillsFreightOffer;
use App\Models\FreightOffer;
use App\Models\Organization;
use App\Models\User;
use App\Support\Freight\FreightOfferFields;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Nouvelle offre en brouillon, même vide. Avec un `client_uuid` déjà connu d'une structure de la personne, renvoie
 * l'offre existante sans la modifier : `$offer->wasRecentlyCreated` distingue les deux cas.
 */
class CreateFreightOffer
{
    use FillsFreightOffer;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return ['client_uuid' => ['sometimes', 'nullable', 'uuid'], ...FreightOfferFields::rules()];
    }

    /** @param  array<string, mixed>  $data */
    public function handle(Organization $organization, User $user, array $data = []): FreightOffer
    {
        Gate::forUser($user)->authorize('draft', $organization);

        $clientUuid = isset($data['client_uuid']) ? strtolower($data['client_uuid']) : null;
        $existing = fn () => $clientUuid === null ? null : $organization->freightOffers()->where('client_uuid', $clientUuid)->first()
            ?? FreightOffer::query()->where('client_uuid', $clientUuid)->whereIn('organization_id', $user->organizations->modelKeys())->first();

        if ($offer = $existing()) {
            return $offer;
        }

        try {
            return DB::transaction(function () use ($organization, $user, $data, $clientUuid) {
                $offer = $this->fill(new FreightOffer(['client_uuid' => $clientUuid]), $data);
                $offer->organization()->associate($organization);
                $offer->creator()->associate($user);
                $offer->save();
                $offer->logActivity('freight_offer.created', by: $user);

                return $offer;
            });
        } catch (UniqueConstraintViolationException $e) {
            return $existing() ?? throw $e; // deux synchronisations simultanées
        }
    }
}
