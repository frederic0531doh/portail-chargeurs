{{-- Réponse 403 `auth.organization_required` (errors/403) : compte valable, mais rattaché à aucune structure. --}}
@extends('portail.auth.layout', ['title' => __('portail.auth.no_organization_title'), 'text' => $exception->getMessage(), 'languageSwitch' => request()->isMethod('GET')])

@section('form')
    <div class="ep-panel ac-panel">
        <span class="ep-label">{{ __('portail.auth.no_organization_invited') }}</span>
        <p class="ep-sm">{{ __('portail.auth.no_organization_text', ['email' => auth()->user()->email]) }}</p>
    </div>
    <x-portail.pill :href="route('help')" icon="arrow" class="ac-submit">{{ __('portail.help.contact') }}</x-portail.pill>
    <form method="post" action="{{ route('logout') }}" class="ac-form">
        @csrf
        <x-portail.pill type="submit" variant="line" style="align-self: flex-start">{{ __('portail.sidebar.logout') }}</x-portail.pill>
    </form>
@endsection
