@extends('portail.auth.layout', ['title' => __('portail.auth.register_title'), 'text' => __('portail.auth.register_text')])

@section('tabs') @include('portail.auth.tabs', ['tab' => 'register']) @endsection

@section('form')
    @if ($open)
        @php
            $selected = is_string(old('profile')) && isset($profiles[old('profile')]) ? old('profile') : null;
            $firstError = $errors->keys()[0] ?? null;
        @endphp
        <form method="post" action="{{ route('register.store') }}" class="ac-form ac-form--register">
            @csrf
            <fieldset class="ac-profiles" @error('profile') aria-describedby="f-profile-erreur" @enderror>
                <legend class="ep-label">{{ __('portail.auth.profile') }} <span class="req" aria-hidden="true">*</span><span class="sr-only"> ({{ __('portail.required') }})</span></legend>
                <div class="ep-chips">
                    @foreach ($profiles as $value => $label)
                        <span class="pf-opt"><input type="radio" class="sr-only" id="f-profile-{{ $value }}" name="profile" value="{{ $value }}" required @checked($value === $selected) @if ($firstError === 'profile' && $loop->first) autofocus @endif><label class="pf" for="f-profile-{{ $value }}">{{ $label }}</label></span>
                    @endforeach
                </div>
                @error('profile')<p class="ep-err" id="f-profile-erreur">{{ $message }}</p>@enderror
            </fieldset>
            <div class="ep-form">
                <x-portail.field name="legal_name" :label="__('portail.auth.legal_name')" required full maxlength="255" autocomplete="organization" />
                <x-portail.field name="ncc" :label="__('portail.auth.ncc')" required maxlength="50" />
                <x-portail.field name="rccm" :label="__('portail.auth.rccm')" required maxlength="100" />
                <x-portail.field name="name" :label="__('portail.auth.representative')" required maxlength="255" autocomplete="name" />
                <x-portail.field name="phone" type="tel" :label="__('portail.auth.phone')" required maxlength="30" placeholder="+225" autocomplete="tel" />
                <x-portail.field name="email" type="email" :label="__('portail.auth.email')" required maxlength="255" autocomplete="email" />
                <x-portail.field name="password" type="password" :label="__('portail.auth.password')" :help="__('portail.auth.password_rule', ['min' => config('portail.auth.password_min_length')])" required autocomplete="new-password" />
            </div>
            @include('portail.auth.terms')
            <x-portail.pill type="submit" icon="arrow" class="ac-submit">{{ __('portail.auth.submit_register') }}</x-portail.pill>
        </form>
    @else
        {{-- Après un envoi refusé, le même message est déjà affiché en haut de la carte. --}}
        @unless (session('error') === __('domain.registration_closed'))
            <p class="flash">{{ __('domain.registration_closed') }}</p>
        @endunless
        @include('portail.auth.contact', ['label' => __('portail.auth.closed_contact')])
        <x-portail.pill :href="route('login')" icon="arrow" class="ac-submit">{{ __('portail.actions.login') }}</x-portail.pill>
    @endif
@endsection
