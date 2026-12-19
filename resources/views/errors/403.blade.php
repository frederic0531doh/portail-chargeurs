{{-- Administration : page d'origine de Laravel, inchangée. Le lien de vérification de l'e-mail et le compte sans structure ont leur propre page. --}}
@extends(match (true) {
    request()->routeIs('verification.verify') => 'portail.auth.verify-expired',
    request()->is('admin', 'admin/*') => 'errors::minimal',
    $exception instanceof \App\Exceptions\PortailException && $exception->errorCode === 'auth.organization_required' => 'portail.auth.no-organization',
    default => 'portail.errors.show',
})

@section('title', __('Forbidden'))
@section('code', '403')
@section('message', __($exception->getMessage() ?: 'Forbidden'))
