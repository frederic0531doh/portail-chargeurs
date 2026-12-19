@extends('portail.auth.layout', ['title' => __('portail.auth.forgot_title'), 'text' => __('portail.auth.forgot_text')])

@section('form')
    {{-- TODO portail-api : envoi du lien de réinitialisation. --}}
    <fieldset class="plain" disabled>
        <legend class="sr-only">{{ __('portail.auth.forgot_title') }}</legend>
        <x-portail.field name="email" type="email" :label="__('portail.auth.email')" required autocomplete="email" />
        <x-portail.pill type="submit" icon="arrow" style="align-self: flex-start" disabled>{{ __('portail.auth.forgot_submit') }}</x-portail.pill>
    </fieldset>
    <p class="ep-sm"><a href="{{ route('login') }}">{{ __('portail.actions.login') }}</a></p>
@endsection
