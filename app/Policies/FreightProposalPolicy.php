<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\FreightProposal;
use App\Models\User;
use App\Policies\Concerns\ChecksFreightMembership;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Proposition d'un transporteur : lue par sa structure, par la structure de l'offre et par les agents de la Bourse de
 * Fret ; tout autre compte reçoit 404. Les droits ne tiennent pas compte du statut (409 dans l'action).
 */
class FreightProposalPolicy
{
    use ChecksFreightMembership;

    public function view(User $user, FreightProposal $proposal): Response
    {
        $allowed = $user->isShipper()
            ? $this->isMember($user, $proposal->organization_id) || $this->isMember($user, $proposal->offer->organization_id)
            : $user->hasStaffRole(StaffRole::FreightManager);

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }

    /** Accepter : titulaire ou gestionnaire de la structure de l'offre, structure vérifiée. */
    public function accept(User $user, FreightProposal $proposal): Response
    {
        return $this->decide($user, $proposal);
    }

    /** Refuser : mêmes droits que l'acceptation. */
    public function reject(User $user, FreightProposal $proposal): Response
    {
        return $this->decide($user, $proposal);
    }

    /** Retirer : titulaire ou gestionnaire du transporteur, sauf structure suspendue. */
    public function withdraw(User $user, FreightProposal $proposal): Response
    {
        return $this->manager($user, $proposal->organization, outsider: $this->outsider($user, $proposal->offer->organization_id));
    }

    private function decide(User $user, FreightProposal $proposal): Response
    {
        if (! $this->isMember($user, $proposal->offer->organization_id)) {
            return $this->outsider($user, $proposal->organization_id);
        }

        return Gate::forUser($user)->inspect('submit', $proposal->offer->organization);
    }

    /** L'autre partie voit la proposition (403) ; un tiers ne sait pas qu'elle existe (404). */
    private function outsider(User $user, ?int $otherPartyId): Response
    {
        return $this->isMember($user, $otherPartyId) ? Response::deny() : Response::denyAsNotFound();
    }
}
