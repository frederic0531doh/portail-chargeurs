{{-- Administration : page d'origine de Laravel, inchangée. Le lien de vérification de l'e-mail garde sa propre page. --}}
@extends(match (true) {
    request()->routeIs('verification.verify') => 'portail.auth.verify-expired',
    request()->is('admin', 'admin/*') => 'errors::minimal',
    default => 'portail.errors.show',
})

@section('title', __('Forbidden'))
@section('code', '403')
@section('message', __($exception->getMessage() ?: 'Forbidden'))
