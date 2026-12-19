<?php

namespace App\Http\Controllers\Portail;

use App\Actions\Account\RegisterShipper;
use App\Actions\Organization\AcceptInvitation;
use App\Actions\Organization\RegisterInvitedMember;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portail\Organization\RegisterInvitedMemberRequest;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Réponse à une invitation reçue par e-mail (MemberInvited). Ouvrir le lien ne change rien : seul un envoi accepte.
 * Hors de `/espace` : la personne peut n'avoir ni compte, ni structure.
 */
class InvitationController extends Controller
{
    public function show(Request $request, string $token): View
    {
        $invitation = OrganizationInvitation::findOpen($token);
        $user = $request->user();

        // Ce que la page propose ; les actions refont leurs contrôles.
        $state = match (true) {
            $invitation === null => 'invalid',
            $user === null => match (true) {
                $invitation->hasAccount() => 'login',
                RegisterShipper::isOpen() => 'register',
                default => 'closed',
            },
            $user->email !== $invitation->email => 'other',
            ! $user->isShipper() => 'staff',
            ! $user->hasVerifiedEmail() => 'verify',
            default => 'accept',
        };

        // Après la connexion ou la vérification de l'e-mail, retour à l'invitation.
        if (in_array($state, ['login', 'verify'], true)) {
            $request->session()->put('url.intended', route('invitation.show', $token));
        }

        // Après un envoi refusé, la page dit déjà que l'invitation n'est plus valable.
        if ($state === 'invalid' && $request->session()->get('error') === __('domain.invitation_invalid')) {
            $request->session()->forget('error');
        }

        return view('portail.auth.invitation', [
            'state' => $state,
            'token' => $token,
            'invitation' => $invitation,
            'user' => $user,
            'current' => $state === 'accept' ? $user->currentOrganization() : null,
            'termsUrl' => Setting::isProvided('links.terms') ? Setting::get('links.terms') : null,
            'contact' => Setting::get('contact'),
        ]);
    }

    public function accept(Request $request, string $token, AcceptInvitation $accept): RedirectResponse
    {
        return $this->joined($request, $request->user(), $accept->handle($token, $request->user()), 'joined');
    }

    public function register(RegisterInvitedMemberRequest $request, string $token, RegisterInvitedMember $register): RedirectResponse
    {
        if (! RegisterShipper::isOpen()) {
            return to_route('invitation.show', $token); // la page l'explique
        }

        $user = $register->handle($token, $request->validated(), app()->getLocale());

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return $this->joined($request, $user, $user->currentOrganization(), 'registered');
    }

    /** Ferme la session en cours, puis rouvre l'invitation pour l'adresse invitée. */
    public function switchAccount(Request $request, string $token): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('invitation.show', $token);
    }

    /** La structure active reste la première rejointe : le message ne laisse pas croire que l'espace a changé. */
    private function joined(Request $request, User $user, Organization $organization, string $message): RedirectResponse
    {
        $request->session()->forget('url.intended');
        $current = $user->currentOrganization();
        $names = ['organization' => $organization->legal_name, 'role' => $user->organizationRole($organization)->label(), 'current' => $current->legal_name];

        return $current->is($organization)
            ? to_route('app.dashboard')->with('success', __('portail.invitation.flash.'.$message, $names))
            : to_route('app.dashboard')->with('info', __('portail.invitation.flash.joined_other', $names));
    }
}
