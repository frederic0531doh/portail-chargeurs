{{-- Réponse 429 du portail (errors/429) : connexion, inscription, mots de passe, renvoi de vérification, contrôle d'un DUT ou d'une carte du chargeur, suivi partagé d'un convoi. --}}
@php
    $seconds = max(1, (int) ($exception->getHeaders()['Retry-After'] ?? 60));
    // Au contrôle d'un DUT ou d'une carte, ce message ne doit pas passer pour un document non valable.
    $texts = match (true) {
        request()->routeIs('verify.dut', 'verify.card') => 'portail.verify.throttled',
        request()->routeIs('track') => 'portail.track.throttled',
        default => 'portail.auth.throttled',
    };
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
