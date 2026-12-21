<?php

use App\Enums\FreightOfferStatus;
use App\Enums\OrganizationRole;
use App\Models\FreightOffer;
use App\Models\FreightProposal;
use App\Models\Organization;
use App\Models\User;

/** Fonctions communes aux tests du module Bourse de Fret (chargées par tests/Pest.php). */

/** @return array<string, mixed> saisie complète d'une offre */
function freightInput(array $data = []): array
{
    return [
        'origin' => 'San Pedro', 'destination' => 'Man', 'goods_type' => 'Ciment en sacs', 'goods_description' => 'Sacs de 50 kg',
        'weight_t' => 28, 'truck_type' => 'flatbed', 'pickup_date' => now(config('portail.timezone'))->addDays(3)->toDateString(), ...$data,
    ];
}

/** Offre complète, au statut voulu (ouverte : clôture dans deux jours). */
function freightOfferAt(FreightOfferStatus $status, Organization $organization, array $data = []): FreightOffer
{
    $offer = FreightOffer::factory()->for($organization)->create(['goods_type' => 'Ciment en sacs']);
    $published = $status !== FreightOfferStatus::Draft;
    $offer->forceFill(['status' => $status, ...($published ? ['published_at' => now(), 'closing_at' => now()->addDays(2)] : []), ...$data])->save();

    return $offer->fresh();
}

/** Transporteur vérifié et son titulaire (ou autre rôle). @return array{0: Organization, 1: User} */
function carrierWithMember(OrganizationRole $role = OrganizationRole::Owner): array
{
    $carrier = Organization::factory()->verified()->carrier()->create();

    return [$carrier, User::factory()->inOrganization($carrier, $role)->create()];
}

function proposalOn(FreightOffer $offer, Organization $carrier, array $data = []): FreightProposal
{
    return FreightProposal::factory()->for($offer, 'offer')->for($carrier)->create($data);
}
