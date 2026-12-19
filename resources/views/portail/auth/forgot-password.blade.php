{{-- La réponse est la même que l'adresse corresponde ou non à un compte. --}}
@extends('portail.auth.layout', ['title' => __('portail.auth.forgot_title'), 'text' => __('portail.auth.forgot_text')])

@section('form')
    <form method="post" action="{{ route('password.email') }}" class="ac-form">
        @csrf
        <x-portail.field name="email" type="email" :label="__('portail.auth.identifier')" required :mark="false" autocomplete="username" placeholder="{{ __('portail.auth.email_example') }}" />
        <x-portail.pill type="submit" icon="arrow" class="ac-submit">{{ __('portail.auth.forgot_submit') }}</x-portail.pill>
    </form>
    <p class="ep-sm"><a href="{{ route('login') }}">{{ __('portail.auth.back_to_login') }}</a></p>
@endsection
