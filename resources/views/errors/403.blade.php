{{-- Seul le lien de vérification de l'e-mail a sa page ; ailleurs, page d'origine de Laravel, inchangée. --}}
@extends(request()->routeIs('verification.verify') ? 'portail.auth.verify-expired' : 'errors::minimal')

@section('title', __('Forbidden'))
@section('code', '403')
@section('message', __($exception->getMessage() ?: 'Forbidden'))
