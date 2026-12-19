{{--
    Invitation à rejoindre une structure, ouverte depuis l'e-mail. `state` : voir InvitationController::show(). Un lien inconnu,
    expiré, annulé ou déjà utilisé donne le même écran. L'acceptation est toujours un envoi, jamais l'ouverture du lien.
--}}
@extends('portail.auth.layout', $state === 'invalid'
    ? ['title' => __('portail.invitation.invalid_title'), 'text' => __('domain.invitation_invalid')]
    : ['title' => __('portail.invitation.title'), 'text' => __('portail.invitation.text', ['organization' => $invitation->organization->legal_name])])

@section('form')
    @if ($state === 'invalid')
        <p class="ep-sm">{{ __('portail.invitation.invalid_text', ['days' => config('portail.organization.invitation_ttl_days')]) }}</p>
        <x-portail.pill :href="route('login')" icon="arrow" class="ac-submit">{{ __($user ? 'portail.actions.my_space' : 'portail.actions.login') }}</x-portail.pill>
    @else
        <div class="ep-panel ac-panel">
            <dl class="dc-dl og-dl">
                <dt>{{ __('portail.invitation.organization') }}</dt><dd>{{ $invitation->organization->legal_name }}</dd>
                <dt>{{ __('portail.organization.invitations.role') }}</dt><dd>{{ $invitation->role->label() }}</dd>
                <dt>{{ __('portail.invitation.address') }}</dt><dd>{{ $invitation->email }}</dd>
                <dt>{{ __('portail.invitation.until') }}</dt><dd>{{ \App\Support\DisplayDate::format($invitation->expires_at) }}</dd>
            </dl>
            <p class="ep-sm">{{ __('portail.organization.roles_about')[$invitation->role->value] }}</p>
        </div>

        @if ($state === 'login')
            <p class="ep-txt">{{ __('portail.invitation.login_text') }}</p>
            <x-portail.pill :href="route('login')" icon="arrow" class="ac-submit">{{ __('portail.invitation.login') }}</x-portail.pill>
            <p class="ep-sm"><a href="{{ route('password.request') }}">{{ __('portail.auth.forgot') }}</a></p>
        @elseif ($state === 'register')
            <p class="ep-txt">{{ __('portail.invitation.register_text') }}</p>
            <form method="post" action="{{ route('invitation.register', $token) }}" class="ac-form" data-once>
                @csrf
                <x-portail.field name="email" type="email" :old="false" :label="__('portail.auth.identifier')" :value="$invitation->email" :mark="false" readonly autocomplete="username" />
                <div class="ep-form">
                    <x-portail.field name="name" :label="__('portail.profile.name')" required maxlength="255" autocomplete="name" />
                    <x-portail.field name="phone" type="tel" :label="__('portail.auth.phone')" required maxlength="30" placeholder="+225" autocomplete="tel" />
                    <x-portail.field name="password" type="password" :label="__('portail.auth.password')" :help="__('portail.auth.password_rule', ['min' => config('portail.auth.password_min_length')])" required full autocomplete="new-password" />
                </div>
                @include('portail.auth.terms')
                <x-portail.pill type="submit" icon="arrow" class="ac-submit">{{ __('portail.invitation.register') }}</x-portail.pill>
            </form>
        @elseif ($state === 'closed')
            <p class="flash">{{ __('portail.invitation.closed') }}</p>
            @include('portail.auth.contact', ['label' => __('portail.auth.closed_contact')])
        @elseif ($state === 'verify')
            <p class="ep-txt">{{ __('portail.invitation.verify_text') }}</p>
            <x-portail.pill :href="route('verification.notice')" icon="arrow" class="ac-submit">{{ __('portail.auth.verify_title') }}</x-portail.pill>
        @elseif ($state === 'accept')
            @if ($current)
                <p class="dc-blocked">{{ __('portail.invitation.second', ['organization' => $invitation->organization->legal_name, 'current' => $current->legal_name]) }}</p>
            @else
                <p class="ep-txt">{{ __('portail.invitation.accept_text', ['email' => $user->email]) }}</p>
            @endif
            <form method="post" action="{{ route('invitation.accept', $token) }}" class="ac-form" data-once>
                @csrf
                <x-portail.pill type="submit" icon="arrow" class="ac-submit">{{ __('portail.invitation.accept') }}</x-portail.pill>
            </form>
        @else
            <p class="dc-blocked">{{ __('portail.invitation.'.$state, ['email' => $user->email, 'invited' => $invitation->email]) }}</p>
            @if ($state === 'other')
                <form method="post" action="{{ route('invitation.switch', $token) }}" class="ac-form" data-once>
                    @csrf
                    <x-portail.pill type="submit" icon="arrow" class="ac-submit">{{ __('portail.invitation.switch') }}</x-portail.pill>
                </form>
            @endif
        @endif
        <p class="ep-sm">{{ __('portail.invitation.ignore') }}</p>
    @endif
@endsection
