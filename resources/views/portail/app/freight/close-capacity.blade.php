{{-- « Plus disponible » (CloseFreightCapacity), avec confirmation sans JavaScript. --}}
<details class="fr-pop">
    <summary class="ep-pill ep-pill--line ep-pill--sm">{{ __('portail.freight.actions.close_capacity') }}<span class="sr-only"> · {{ \App\Http\Controllers\Portail\Support\FreightScreen::route($capacity) }}</span></summary>
    <form method="post" action="{{ route('app.freight.capacities.close', $capacity) }}" class="fr-pop-body" data-once>
        @csrf
        <p class="ep-sm">{{ __('portail.freight.confirm.close_capacity') }}</p>
        <x-portail.pill type="submit" small>{{ __('portail.freight.actions.confirm_close_capacity') }}</x-portail.pill>
    </form>
</details>
