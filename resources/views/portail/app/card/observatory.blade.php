{{--
    Observatoire des Transports et de la Logistique (App-CarteChargeur.dc.html, #observatoire) : publications lisibles
    par le chargeur (ObservatoryPublication::visibleTo), puis dernière valeur des indicateurs par mode (IndicatorSeries).
    Sans donnée : état vide, aucune valeur inventée.
--}}
@php
    use App\Http\Controllers\Portail\Support\ObservatoryScreen;
    use App\Support\DisplayDate;
@endphp
<section id="observatoire" class="cc-otl" aria-labelledby="cc-otl">
    <h2 class="mx-eyebrow" id="cc-otl">{{ __('portail.services.otl_long') }}</h2>

    @forelse ($publications as $publication)
        <a href="{{ route('observatory.publications.download', $publication) }}" class="ep-row cc-otl-row">
            <span class="cc-otl-text">
                <x-portail.translated :model="$publication" field="title" class="ep-label" />
                @if (filled($publication->t('summary')))
                    <x-portail.translated :model="$publication" field="summary" class="ep-xs cc-otl-summary" />
                @endif
                <span class="ep-xs">{{ implode(' · ', array_filter([$publication->kind->label(), DisplayDate::format($publication->published_at), ObservatoryScreen::file($publication), $publication->is_public ? null : __('portail.observatory.reserved')])) }}</span>
            </span>
            <x-portail.icon name="download" size="18" stroke="2" />
            <span class="sr-only">{{ __('portail.observatory.download') }}</span>
        </a>
    @empty
        <x-portail.empty-state icon="otl" :title="__('portail.observatory.publications_empty')" :text="__('portail.observatory.publications_empty_text')" />
    @endforelse

    <div class="ep-row cc-otl-row cc-otl-indicators" role="group" aria-labelledby="cc-indicators">
        <span class="cc-otl-text">
            <h3 class="ep-label" id="cc-indicators">{{ __('portail.observatory.indicators') }}</h3>
            <span class="ep-xs">{{ __('portail.observatory.indicators_text') }}</span>
        </span>

        @forelse ($indicators as $group)
            <div class="cc-mode">
                <h4 class="ep-xs cc-mode-title">{{ $group['mode']->label() }}</h4>
                <dl class="cc-values">
                    @foreach ($group['series'] as $series)
                        <div class="cc-value">
                            <dt>{{ $series['label'] }}</dt>
                            <dd>
                                <b>{{ $series['value'] }}@if (filled($series['unit']))&nbsp;{{ $series['unit'] }}@endif</b>
                                <span class="ep-xs">{{ $series['period'] }}@if (filled($series['source'])) · {{ __('portail.observatory.source', ['source' => $series['source']]) }}@endif</span>
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        @empty
            <p class="ep-sm">{{ __('portail.observatory.indicators_empty') }}</p>
        @endforelse
    </div>
</section>
