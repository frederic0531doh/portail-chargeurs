<?php

namespace App\Policies;

use App\Enums\FreightOfferStatus;
use App\Enums\StaffRole;
use App\Models\FreightOffer;
use App\Models\User;
use App\Policies\Concerns\ChecksFreightMembership;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Droits sur une offre de fret, sans le statut : une action impossible au statut actuel donne 409, pas 403. Pour afficher
 * un bouton, App\Support\Freight\FreightAbilities ajoute le statut. Création : `draft` sur la structure ; proposer :
 * `offerTransport` sur la structure du transporteur (OrganizationPolicy).
 */
class FreightOfferPolicy extends OrganizationOwnedPolicy
{
    use ChecksFreightMembership;

    protected function staffRoles(): array
    {
        return [StaffRole::FreightManager];
    }

    /**
     * Membres de la structure, agents de la Bourse de Fret, tout chargeur tant que l'offre est sur la place de marché,
     * et les structures qui y ont fait une proposition. Sinon 404.
     *
     * @param  FreightOffer  $record
     */
    public function view(User $user, Model $record): Response
    {
        if (! $user->isShipper() || $this->isMember($user, $record->organization_id)) {
            return parent::view($user, $record);
        }

        $visible = $this->hasOrganization($user) && (
            ($record->isReceivingProposals() && $record->organization->isVerified())
            || $record->proposals()->whereIn('organization_id', $user->organizations->modelKeys())->exists()
        );

        return $visible ? Response::allow() : Response::denyAsNotFound();
    }

    /** Liste des agents. */
    public function viewAny(User $user): bool
    {
        return $this->officer($user);
    }

    // --- Chargeur ---

    /** Modifier un brouillon : tout membre, sauf structure suspendue. */
    public function update(User $user, FreightOffer $offer): Response
    {
        return Gate::forUser($user)->inspect('draft', $offer->organization);
    }

    /** Publier : titulaire ou gestionnaire, structure vérifiée. */
    public function publish(User $user, FreightOffer $offer): Response
    {
        return Gate::forUser($user)->inspect('submit', $offer->organization);
    }

    /** Un brouillon : tout membre. Une offre publiée : titulaire ou gestionnaire. */
    public function cancel(User $user, FreightOffer $offer): Response
    {
        return $this->manager($user, $offer->organization, anyRole: $offer->status === FreightOfferStatus::Draft);
    }

    /** Clôturer une offre attribuée, une fois le transport fait. */
    public function close(User $user, FreightOffer $offer): Response
    {
        return $this->manager($user, $offer->organization);
    }

    // --- Agents de l'OIC ---

    /** Retirer une offre publiée de la place de marché, avec un motif. */
    public function moderate(User $user, FreightOffer $offer): bool
    {
        return $this->officer($user);
    }

    private function officer(User $user): bool
    {
        return $user->hasStaffRole(...$this->staffRoles());
    }
}
