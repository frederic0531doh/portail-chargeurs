<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Organization\ChangeOrganizationIdentity;
use App\Actions\Organization\LeaveOrganization;
use App\Actions\Organization\ResubmitOrganization;
use App\Actions\Organization\SwitchOrganization;
use App\Actions\Organization\UpdateOrganizationContact;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\UploadLimit;
use App\Http\Requests\Portail\Organization\ChangeIdentityRequest;
use App\Http\Requests\Portail\Organization\ReplaceDocumentRequest;
use App\Http\Requests\Portail\Organization\ResubmitRequest;
use App\Http\Requests\Portail\Organization\StoreDocumentRequest;
use App\Http\Requests\Portail\Organization\UpdateContactRequest;
use App\Models\Organization;
use App\Support\Organization\OrganizationAbilities;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * « Ma structure ». La page montre la structure active ; chaque envoi porte l'identifiant de la structure affichée, pour
 * qu'une page restée ouverte n'agisse jamais sur une autre. Routes d'envoi : `can:view,organization` répond 404 ailleurs.
 */
class OrganizationController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();
        $organization = $user->currentOrganization();
        $can = OrganizationAbilities::for($user, $organization);
        $replaced = $request->query('piece');

        UploadLimit::shareRefusal($request, is_string($replaced) ? ReplaceDocumentRequest::bag($replaced) : StoreDocumentRequest::BAG, 'organization');

        return view('portail.app.organization', [
            'user' => $user,
            'organization' => $organization,
            'others' => $user->organizations->reject(fn (Organization $other) => $other->is($organization)),
            'role' => $user->organizationRole($organization),
            'can' => $can,
            'documents' => $can['can_view_documents'] ? $organization->documents()->get() : null,
            'members' => $can['can_manage_members'] ? $organization->members()->orderByPivot('id')->get() : null,
            'invitations' => $can['can_manage_members'] ? $organization->invitations()->unanswered()->latest('id')->get() : null,
        ]);
    }

    public function contact(UpdateContactRequest $request, Organization $organization, UpdateOrganizationContact $update): RedirectResponse
    {
        $update->handle($organization, $request->user(), $request->validated());

        return to_route('app.organization')->with('success', __('portail.organization.flash.contact'));
    }

    public function identity(ChangeIdentityRequest $request, Organization $organization, ChangeOrganizationIdentity $change): RedirectResponse
    {
        $changed = ! $change->handle($organization, $request->user(), $request->validated())->isVerified();

        return $changed
            ? to_route('app.organization')->with('success', __('portail.organization.flash.identity'))
            : to_route('app.organization')->with('info', __('portail.organization.flash.identity_unchanged'));
    }

    public function resubmit(ResubmitRequest $request, Organization $organization, ResubmitOrganization $resubmit): RedirectResponse
    {
        $resubmit->handle($organization, $request->user(), $request->validated());

        return to_route('app.organization')->with('success', __('portail.organization.flash.resubmitted'));
    }

    /** Toujours vers le tableau de bord : jamais sur un dossier de l'ancienne structure. */
    public function activate(Request $request, Organization $organization, SwitchOrganization $switch): RedirectResponse
    {
        $switch->handle($request->user(), $organization);

        return to_route('app.dashboard')->with('success', __('portail.organization.flash.switched', ['organization' => $organization->legal_name]));
    }

    public function leave(Request $request, Organization $organization, LeaveOrganization $leave): RedirectResponse
    {
        $user = $request->user();
        $names = ['organization' => $organization->legal_name];

        if (! $leave->handle($organization, $user)) {
            $current = $user->unsetRelation('organizations')->currentOrganization();

            return to_route('app.dashboard')->with('success', __('portail.organization.flash.left', [...$names, 'current' => $current->legal_name]));
        }

        // Plus aucune structure : toutes les connexions du compte sont déjà fermées, il reste celle-ci.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('success', __('portail.organization.flash.left_last', $names));
    }
}
