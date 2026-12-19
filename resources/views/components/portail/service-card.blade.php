{{-- Carte d'un service. `service` : modèle Service, ou tableau d'exemple aux mêmes clés. --}}
@props(['service'])
<a href="{{ route('services.show', data_get($service, 'slug')) }}" {{ $attributes->merge(['class' => 'ep-card', 'style' => 'padding: 26px; gap: 14px']) }}>
    <span style="display: flex; justify-content: space-between; align-items: flex-start">
        <span class="pt-ic"><x-portail.icon :name="data_get($service, 'icon') ?? ''" /></span>
        <span class="pt-sig">{{ data_get($service, 'code') }}</span>
    </span>
    <x-portail.translated :model="$service" field="title" class="ep-h4" style="font-size: 20px; line-height: 26px" />
    <x-portail.translated :model="$service" field="summary" class="ep-sm" />
    <span style="display: flex; flex-direction: column; gap: 10px; margin-top: auto; padding-top: 14px; border-top: 1px solid #EAF1F8">
        <span class="pt-lock"><x-portail.icon :name="data_get($service, 'requires_account') ? 'lock' : 'eye'" size="15" stroke="2" /><x-portail.translated :model="$service" field="access_note" /></span>
        <span class="ep-go" style="margin-top: 0">{{ __('portail.actions.see_sheet') }} <x-portail.icon name="arrow" size="17" stroke="2" /></span>
    </span>
</a>
