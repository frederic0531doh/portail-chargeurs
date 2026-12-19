@extends('portail.auth.layout', ['title' => __('portail.auth.login_title'), 'text' => __('portail.auth.login_text')])

@section('tabs') @include('portail.auth.tabs', ['tab' => 'login']) @endsection

@section('form')
    {{-- TODO portail-api : <form method="post"> vers l'action de connexion ; retirer « disabled » à ce moment-là. --}}
    <fieldset class="plain" disabled>
        <legend class="sr-only">{{ __('portail.actions.login') }}</legend>
        <x-portail.field name="email" :label="__('portail.auth.identifier')" autocomplete="username" />
        <x-portail.field name="password" type="password" :label="__('portail.auth.password')" autocomplete="current-password" />
        <x-portail.pill type="submit" icon="arrow" style="justify-content: space-between; min-height: 54px" disabled>{{ __('portail.actions.login') }}</x-portail.pill>
    </fieldset>
    <p class="ep-sm"><a href="{{ route('password.request') }}">{{ __('portail.auth.forgot') }}</a> · <a href="{{ route('home') }}">{{ __('portail.actions.guest') }}</a></p>
@endsection
