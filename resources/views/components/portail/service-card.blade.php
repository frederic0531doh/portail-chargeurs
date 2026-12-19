{{-- Carte d'un service. `service` : modèle Service (traduit par t()) ou tableau d'exemple aux mêmes clés. --}}
@props(['service'])
@php
    $translated = is_object($service) && method_exists($service, 't');
    $text = fn (string $key) => $translated ? $service->t($key) : data_get($service, $key.'_fr');
@endphp
<a href="{{ route('services.show', data_get($service, 'slug')) }}" {{ $attributes->merge(['class' => 'ep-card', 'style' => 'padding: 26px; gap: 14px']) }}>
    <span style="display: flex; justify-content: space-between; align-items: flex-start">
        <span class="pt-ic"><x-portail.icon :name="data_get($service, 'icon')" /></span>
        <span class="pt-sig">{{ data_get($service, 'code') }}</span>
    </span>
    <span class="ep-h4" style="font-size: 20px; line-height: 26px" @unless ($translated) lang="fr" @endunless>{{ $text('title') }}</span>
    <span class="ep-sm" @unless ($translated) lang="fr" @endunless>{{ $text('summary') }}</span>
    <span style="display: flex; flex-direction: column; gap: 10px; margin-top: auto; padding-top: 14px; border-top: 1px solid #EAF1F8">
        <span class="pt-lock" @unless ($translated) lang="fr" @endunless><x-portail.icon :name="data_get($service, 'requires_account') ? 'lock' : 'eye'" size="15" stroke="2" />{{ $text('access_note') }}</span>
        <span class="ep-go" style="margin-top: 0">{{ __('portail.actions.see_sheet') }} <x-portail.icon name="arrow" size="17" stroke="2" /></span>
    </span>
</a>
