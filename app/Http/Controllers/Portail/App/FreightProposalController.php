<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Freight\AcceptFreightProposal;
use App\Actions\Freight\RejectFreightProposal;
use App\Actions\Freight\SubmitFreightProposal;
use App\Actions\Freight\WithdrawFreightProposal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portail\Freight\StoreFreightProposalRequest;
use App\Models\FreightOffer;
use App\Models\FreightProposal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Propositions des transporteurs, depuis la fiche d'une offre. Les routes passent par `can:view,offer` et cherchent la
 * proposition dans l'offre ; chaque action vérifie ses droits (404 pour un tiers, 403 pour l'autre partie).
 */
class FreightProposalController extends Controller
{
    /** Au nom de la structure active (transporteur) ; la route porte CheckShownOrganization. */
    public function store(StoreFreightProposalRequest $request, FreightOffer $offer, SubmitFreightProposal $submit): RedirectResponse
    {
        $submit->handle($offer, $request->user()->currentOrganization(), $request->user(), $request->validated());

        return $this->back($offer, 'proposed');
    }

    public function accept(Request $request, FreightOffer $offer, FreightProposal $proposal, AcceptFreightProposal $accept): RedirectResponse
    {
        $accept->handle($proposal, $request->user());

        return $this->back($offer, 'accepted');
    }

    public function reject(Request $request, FreightOffer $offer, FreightProposal $proposal, RejectFreightProposal $reject): RedirectResponse
    {
        $reject->handle($proposal, $request->user());

        return $this->back($offer, 'rejected');
    }

    public function withdraw(Request $request, FreightOffer $offer, FreightProposal $proposal, WithdrawFreightProposal $withdraw): RedirectResponse
    {
        $withdraw->handle($proposal, $request->user());

        return $this->back($offer, 'withdrawn');
    }

    private function back(FreightOffer $offer, string $message): RedirectResponse
    {
        return redirect(route('app.freight.offers.show', $offer).'#propositions')->with('success', __('portail.freight.flash.'.$message));
    }
}
