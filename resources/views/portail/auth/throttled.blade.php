{{-- Réponse 429 du portail (errors/429) : connexion, inscription, mots de passe, renvoi de vérification, contrôle d'un DUT. --}}
@php
    $seconds = max(1, (int) ($exception->getHeaders()['Retry-After'] ?? 60));
    // Au contrôle d'un DUT, ce message ne doit pas passer pour un document non valable.
    $texts = request()->routeIs('verify.dut') ? 'portail.verify.throttled' : 'portail.auth.throttled';
    $back = request()->isMethod('GET') ? request()->fullUrl() : url()->previous(route('login'));
@endphp
@extends('portail.auth.layout', [
    'title' => __($texts.'_title'),
    'text' => trans_choice($texts.'_text', $seconds),
    'languageSwitch' => false,
])

@section('form')
    <x-portail.pill :href="$back" icon="arrow" class="ac-submit">{{ __('portail.auth.throttled_back') }}</x-portail.pill>
@endsection
