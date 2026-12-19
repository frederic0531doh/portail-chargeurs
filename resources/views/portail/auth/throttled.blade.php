{{-- Réponse 429 du portail (errors/429) : connexion, inscription, mots de passe, renvoi de vérification. --}}
@php
    $seconds = max(1, (int) ($exception->getHeaders()['Retry-After'] ?? 60));
    $back = request()->isMethod('GET') ? request()->fullUrl() : url()->previous(route('login'));
@endphp
@extends('portail.auth.layout', [
    'title' => __('portail.auth.throttled_title'),
    'text' => trans_choice('portail.auth.throttled_text', $seconds),
    'languageSwitch' => false,
])

@section('form')
    <x-portail.pill :href="$back" icon="arrow" class="ac-submit">{{ __('portail.auth.throttled_back') }}</x-portail.pill>
@endsection
