@extends('portail.auth.layout', ['title' => __('portail.auth.verify_title'), 'text' => __('portail.auth.verify_text')])

@section('form')
    @if (session('status') === \Laravel\Fortify\Fortify::VERIFICATION_LINK_SENT)
        <p class="flash flash--ok" role="status">{{ __('portail.auth.verify_sent') }}</p>
    @endif
    <p class="ep-txt ac-break">{{ __('portail.auth.verify_open', ['email' => $user->email, 'minutes' => config('auth.verification.expire', 60)]) }}</p>
    @if ($organization)
        <div class="ep-panel ac-panel">
            <span class="ep-label">{{ __('portail.app.organization') }}</span>
            <span><x-portail.status-badge :status="$organization->verification_status" /></span>
            @if ($organization->verification_status === \App\Enums\VerificationStatus::Pending)
                <p class="ep-sm">{{ __('portail.auth.verify_organization') }}</p>
            @endif
        </div>
    @endif
    <form method="post" action="{{ route('verification.send') }}" class="ac-form">
        @csrf
        <x-portail.pill type="submit" icon="arrow" class="ac-submit">{{ __('portail.auth.verify_resend') }}</x-portail.pill>
    </form>
    @if ($user->isShipper() && $organization)
        {{-- Replié par défaut ; rouvert après un envoi refusé. Fonctionne sans JavaScript. --}}
        <details class="ep-panel ac-panel ac-fix" @if ($errors->getBag('correctEmail')->any() || old('email') !== null) open @endif>
            <summary class="ep-label">{{ __('portail.auth.verify_wrong') }}</summary>
            <form method="post" action="{{ route('verification.email.update') }}" class="ac-form">
                @csrf
                @method('PUT')
                <p class="ep-sm">{{ __('portail.auth.correct_text') }}</p>
                <x-portail.field name="email" type="email" bag="correctEmail" :label="__('portail.auth.correct_email')" :value="$user->email" required :mark="false" maxlength="255" autocomplete="email" />
                <x-portail.field name="current_password" type="password" bag="correctEmail" :label="__('portail.auth.correct_password')" required :mark="false" autocomplete="current-password" />
                <x-portail.pill type="submit" variant="blue" icon="arrow" class="ac-submit">{{ __('portail.auth.correct_submit') }}</x-portail.pill>
            </form>
        </details>
    @endif
    <form method="post" action="{{ route('logout') }}" class="ac-form">
        @csrf
        <x-portail.pill type="submit" variant="line" style="align-self: flex-start">{{ __('portail.sidebar.logout') }}</x-portail.pill>
    </form>
    @include('portail.auth.contact', ['label' => __('portail.auth.verify_contact')])
@endsection
