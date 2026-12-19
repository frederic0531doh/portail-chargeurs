{{-- Connexion par e-mail seulement : le « numéro de compte chargeur » de la maquette est à définir par l'OIC. --}}
@extends('portail.auth.layout', ['title' => __('portail.auth.login_title'), 'text' => __('portail.auth.login_text')])

@section('tabs') @include('portail.auth.tabs', ['tab' => 'login']) @endsection

@section('form')
    <form method="post" action="{{ route('login.store') }}" class="ac-form">
        @csrf
        <x-portail.field name="email" type="email" :label="__('portail.auth.identifier')" required :mark="false" autocomplete="username" placeholder="{{ __('portail.auth.email_example') }}" />
        <x-portail.field name="password" type="password" :label="__('portail.auth.password')" required :mark="false" autocomplete="current-password" placeholder="••••••••" />
        <div class="ac-line">
            <label class="ep-check" for="f-remember"><input id="f-remember" name="remember" type="checkbox" value="1" @checked(old('remember'))>{{ __('portail.auth.remember') }}</label>
            <a href="{{ route('password.request') }}">{{ __('portail.auth.forgot') }}</a>
        </div>
        <x-portail.pill type="submit" icon="arrow" class="ac-submit">{{ __('portail.actions.login') }}</x-portail.pill>
    </form>
    <div class="ep-panel ac-panel">
        <span class="ep-label">{{ __('portail.auth.first_visit') }}</span>
        <p class="ep-sm">{{ __('portail.auth.first_visit_text') }} <a href="{{ route('home') }}">{{ __('portail.auth.browse') }}</a></p>
    </div>
@endsection
