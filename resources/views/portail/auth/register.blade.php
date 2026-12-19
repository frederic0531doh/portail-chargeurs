@extends('portail.auth.layout', ['title' => __('portail.auth.register_title'), 'text' => __('portail.auth.register_text')])

@section('tabs') @include('portail.auth.tabs', ['tab' => 'register']) @endsection

@section('form')
    {{-- TODO portail-api : <form method="post"> vers l'action d'inscription ; choix du profil à intégrer avec l'écran. --}}
    <fieldset class="plain" disabled>
        <legend class="sr-only">{{ __('portail.auth.register_title') }}</legend>
        <div class="ep-form">
            <x-portail.field name="legal_name" :label="__('portail.auth.legal_name')" required full />
            <x-portail.field name="ncc" :label="__('portail.auth.ncc')" required />
            <x-portail.field name="rccm" :label="__('portail.auth.rccm')" required />
            <x-portail.field name="name" :label="__('portail.auth.representative')" required autocomplete="name" />
            <x-portail.field name="phone" type="tel" :label="__('portail.auth.phone')" required placeholder="+225" autocomplete="tel" />
            <x-portail.field name="email" type="email" :label="__('portail.auth.email')" required autocomplete="email" />
            <x-portail.field name="password" type="password" :label="__('portail.auth.password')" required autocomplete="new-password" />
        </div>
        <x-portail.pill type="submit" icon="arrow" style="justify-content: space-between; min-height: 54px" disabled>{{ __('portail.auth.submit_register') }}</x-portail.pill>
    </fieldset>
@endsection
