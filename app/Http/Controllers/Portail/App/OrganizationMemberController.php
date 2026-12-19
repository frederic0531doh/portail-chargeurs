<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Organization\CancelInvitation;
use App\Actions\Organization\ChangeMemberRole;
use App\Actions\Organization\InviteMember;
use App\Actions\Organization\RemoveMember;
use App\Actions\Organization\ResendInvitation;
use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portail\Organization\ChangeRoleRequest;
use App\Http\Requests\Portail\Organization\InviteMemberRequest;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\DisplayDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Membres et invitations, gérés par un titulaire. Le membre et l'invitation sont cherchés dans la structure de l'adresse. */
class OrganizationMemberController extends Controller
{
    public function update(ChangeRoleRequest $request, Organization $organization, User $member, ChangeMemberRole $change): RedirectResponse
    {
        $role = $request->enum('role', OrganizationRole::class);
        $change->handle($organization, $request->user(), $member, $role);

        return $this->done('role', ['name' => $member->name, 'role' => $role->label()]);
    }

    public function destroy(Request $request, Organization $organization, User $member, RemoveMember $remove): RedirectResponse
    {
        $remove->handle($organization, $request->user(), $member);

        return $this->done('member_removed', ['name' => $member->name]);
    }

    /** Même réponse que l'adresse ait un compte ou non. */
    public function invite(InviteMemberRequest $request, Organization $organization, InviteMember $invite): RedirectResponse
    {
        return $this->sent('invited', $invite->handle($organization, $request->user(), $request->validated('email'), $request->enum('role', OrganizationRole::class)));
    }

    public function resend(Request $request, Organization $organization, OrganizationInvitation $invitation, ResendInvitation $resend): RedirectResponse
    {
        return $this->sent('resent', $resend->handle($invitation, $request->user()));
    }

    public function cancel(Request $request, Organization $organization, OrganizationInvitation $invitation, CancelInvitation $cancel): RedirectResponse
    {
        $cancel->handle($invitation, $request->user());

        return $this->done('invitation_cancelled');
    }

    private function sent(string $message, OrganizationInvitation $invitation): RedirectResponse
    {
        return $this->done($message, ['email' => $invitation->email, 'date' => DisplayDate::format($invitation->expires_at)]);
    }

    /** @param  array<string, string>  $replace */
    private function done(string $message, array $replace = []): RedirectResponse
    {
        return to_route('app.organization')->with('success', __('portail.organization.flash.'.$message, $replace));
    }
}
