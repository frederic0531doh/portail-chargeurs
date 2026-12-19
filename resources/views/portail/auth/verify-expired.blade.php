{{-- Réponse 403 d'un lien de vérification périmé, modifié ou destiné à un autre compte (errors/403). --}}
@extends('portail.auth.layout', ['title' => __('portail.auth.verify_expired_title'), 'text' => __('portail.auth.verify_expired_text'), 'languageSwitch' => false])

@section('form')
    <x-portail.pill :href="route('verification.notice')" icon="arrow" class="ac-submit">{{ __('portail.auth.verify_expired_again') }}</x-portail.pill>
@endsection
