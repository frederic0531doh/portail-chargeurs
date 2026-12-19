{{-- Sélecteur FR | EN : renvoie vers la même page dans l'autre langue (route locale.switch). --}}
@props(['light' => false])
@php
    $query = request()->getQueryString();
    $back = request()->getPathInfo().($query ? '?'.$query : '');
@endphp
<form method="get" action="{{ route('locale.switch', app()->getLocale()) }}" role="group" aria-label="{{ __('portail.language') }}" {{ $attributes->class(['lgs', 'lgs--light' => $light]) }}>
    <input type="hidden" name="retour" value="{{ $back }}">
    @foreach (['fr', 'en'] as $locale)
        <button type="submit" formaction="{{ route('locale.switch', $locale) }}" @class(['lg', 'lg--light' => $light, 'on' => app()->isLocale($locale)]) aria-pressed="{{ app()->isLocale($locale) ? 'true' : 'false' }}" lang="{{ $locale }}">{{ strtoupper($locale) }}</button>
    @endforeach
</form>
