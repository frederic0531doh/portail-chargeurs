{{--
    Sélecteur FR | EN : renvoie vers la même page dans l'autre langue (route locale.switch). Une page à adresse signée
    partage `localeLinks` ([langue => adresse signée]) : la signature ne survivrait pas au changement de préfixe.
--}}
@props(['light' => false])
@php
    $query = request()->getQueryString();
    $back = request()->getPathInfo().($query ? '?'.$query : '');
    $links = view()->shared('localeLinks');
@endphp
@if (is_array($links))
    <div role="group" aria-label="{{ __('portail.language') }}" {{ $attributes->class(['lgs', 'lgs--light' => $light]) }}>
        @foreach (['fr', 'en'] as $locale)
            <a href="{{ $links[$locale] }}" @class(['lg', 'lg--link', 'lg--light' => $light, 'on' => app()->isLocale($locale)]) @if (app()->isLocale($locale)) aria-current="true" @endif lang="{{ $locale }}" hreflang="{{ $locale }}">{{ strtoupper($locale) }}</a>
        @endforeach
    </div>
@else
<form method="get" action="{{ route('locale.switch', app()->getLocale()) }}" role="group" aria-label="{{ __('portail.language') }}" {{ $attributes->class(['lgs', 'lgs--light' => $light]) }}>
    <input type="hidden" name="retour" value="{{ $back }}">
    @foreach (['fr', 'en'] as $locale)
        <button type="submit" formaction="{{ route('locale.switch', $locale) }}" @class(['lg', 'lg--light' => $light, 'on' => app()->isLocale($locale)]) aria-pressed="{{ app()->isLocale($locale) ? 'true' : 'false' }}" lang="{{ $locale }}">{{ strtoupper($locale) }}</button>
    @endforeach
</form>
@endif
