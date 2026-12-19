{{-- Lien reçu par e-mail, commun aux chargeurs et aux agents de l'OIC. Fortify renvoie chacun vers sa page de connexion. --}}
@extends('portail.auth.layout', $valid
    ? ['title' => __('portail.auth.reset_title'), 'text' => __('portail.auth.reset_text')]
    : ['title' => __('portail.auth.reset_invalid_title'), 'text' => __('portail.auth.reset_invalid_text', ['minutes' => config('auth.passwords.users.expire')])])

@section('form')
    @if ($valid)
        <form method="post" action="{{ route('password.update') }}" class="ac-form">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <x-portail.field name="email" type="email" :label="__('portail.auth.identifier')" :value="$email" required :mark="false" readonly autocomplete="username" />
            <x-portail.field name="password" type="password" :label="__('portail.auth.new_password')" :help="__('portail.auth.password_rule', ['min' => config('portail.auth.password_min_length')])" required :mark="false" autocomplete="new-password" />
            <x-portail.field name="password_confirmation" type="password" :label="__('portail.auth.password_confirmation')" required :mark="false" autocomplete="new-password" />
            <x-portail.pill type="submit" icon="arrow" class="ac-submit">{{ __('portail.auth.reset_submit') }}</x-portail.pill>
        </form>
    @else
        <x-portail.pill :href="route('password.request')" icon="arrow" class="ac-submit">{{ __('portail.auth.reset_again') }}</x-portail.pill>
        <p class="ep-sm"><a href="{{ route('login') }}">{{ __('portail.auth.back_to_login') }}</a></p>
    @endif
@endsection
