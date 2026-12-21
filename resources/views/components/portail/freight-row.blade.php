{{--
    Ligne de la Bourse de Fret (article .of d'App-BourseFret.dc.html) : trajet, qui publie, trois repères, pastille et
    action (slot). `row` : FreightScreen::offerRow(), capacityRow() ou proposalRow().
--}}
@props(['row'])
<article {{ $attributes->merge(['class' => 'of']) }}>
    <div class="rt">
        <span class="pt-ic of-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $row['icon'] }}"></path></svg></span>
        <span class="of-who"><b>{{ $row['from'] }} → {{ $row['to'] }}</b><span class="ep-xs">{{ $row['who'] }}</span></span>
    </div>
    <div class="of-chips">
        @foreach ($row['chips'] as $chip)<span class="ep-chip ep-chip--tint">{{ $chip }}</span>@endforeach
    </div>
    <div class="of-end">
        <x-portail.status-badge :label="$row['label']" :color="$row['color']" />
        {{ $slot }}
    </div>
</article>
