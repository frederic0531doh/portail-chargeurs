<?php

namespace App\Actions\Freight;

use App\Actions\Freight\Concerns\LocksFreight;
use App\Events\FreightProposalStatusChanged;
use App\Exceptions\ActionRefused;
use App\Models\FreightOffer;
use App\Models\FreightProposal;
use App\Models\Organization;
use App\Models\User;
use App\Support\Freight\FreightOfferFields;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Proposition d'un transporteur (`pending`), au nom de sa structure. L'offre est verrouillée : deux envois simultanés de
 * la même structure ne créent pas deux propositions en attente.
 */
class SubmitFreightProposal
{
    use LocksFreight;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'price_xof' => ['required', 'integer', 'min:1', 'max:'.FreightOfferFields::MAX_XOF],
            'trucks_count' => ['sometimes', 'integer', 'min:1', 'max:999'],
            'message' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    public function handle(FreightOffer $offer, Organization $carrier, User $user, array $data): FreightProposal
    {
        Gate::forUser($user)->authorize('offerTransport', $carrier);

        if (isset($data['message']) && is_string($data['message'])) {
            $data['message'] = trim($data['message']) === '' ? null : trim($data['message']);
        }

        $data = Validator::make($data, self::rules())->validate();

        return DB::transaction(function () use ($offer, $carrier, $user, $data) {
            $this->lock($offer);

            if ($offer->organization_id === $carrier->getKey()) {
                throw ActionRefused::because('freight.own_offer');
            }

            if (! $offer->isReceivingProposals()) {
                throw ActionRefused::because('freight.offer_closed');
            }

            if ($offer->pendingProposals()->where('organization_id', $carrier->getKey())->exists()) {
                throw ActionRefused::because('freight.proposal_exists');
            }

            $proposal = new FreightProposal([
                'price_xof' => $data['price_xof'],
                'trucks_count' => $data['trucks_count'] ?? 1,
                'message' => $data['message'] ?? null,
            ]);
            $proposal->offer()->associate($offer);
            $proposal->organization()->associate($carrier);
            $proposal->creator()->associate($user);
            $proposal->save();
            $proposal->logActivity('freight_proposal.created', ['offer' => $offer->reference], $user);
            FreightProposalStatusChanged::dispatch($proposal);

            return $proposal;
        });
    }
}
