{{--
    App-BourseFret.dc.html : onglets (un onglet = une page), filtres, liste des offres ou des camions, et formulaire de
    publication à droite (offre ; camions sur l'onglet « Camions disponibles » pour un transporteur). Onglet « Mes
    publications » : offres, propositions et camions de la structure active. Boutons selon FreightAbilities.
--}}
@php
    use App\Support\Freight\FreightAbilities;
    use App\Support\Freight\FreightContacts;

    $user = auth()->user();
    $tabLinks = collect($tabs)->mapWithKeys(fn (string $key) => [$key => [
        'label' => __('portail.freight_tabs.'.$key),
        'href' => route('app.freight.index', ['onglet' => $key]),
    ]])->all();
    $filterFields = $tab === 'offres'
        ? ['origine' => 'origin', 'destination' => 'destination', 'marchandise' => 'goods']
        : ['origine' => 'origin', 'destination' => 'destination', 'camion' => 'truck_type'];
@endphp
@extends('layouts.portail-app', ['active' => 'fret', 'title' => __('portail.app.freight')])

@section('content')
    <div class="fr">
        <div class="fr-head">
            <div class="fr-intro">
                <span class="mx-eyebrow">{{ __('portail.footer.online') }}</span>
                <h1 class="ep-h2 fr-title">{{ __('portail.app.freight') }}</h1>
                <p class="ep-sm">{{ __('portail.app.freight_text') }}</p>
            </div>
            <x-portail.tabs :label="__('portail.freight.tabs')" :active="$tab" :tabs="$tabLinks" />
        </div>

        @if ($notice)
            <p class="flash" role="status">{{ $notice }} <a href="{{ route('app.organization') }}">{{ __('portail.dashboard.organization_links.statut') }}</a></p>
        @endif

        @if ($tab !== 'publications')
            <form method="get" action="{{ route('app.freight.index') }}" class="ep-card fr-filters" role="search" aria-label="{{ __('portail.freight.filters.label') }}">
                <input type="hidden" name="onglet" value="{{ $tab }}">
                @foreach ($filterFields as $name => $label)
                    <div class="ep-field fr-filter">
                        <label for="filtre-{{ $name }}">{{ __('portail.freight.filters.'.$label) }}</label>
                        <select id="filtre-{{ $name }}" name="{{ $name }}" class="ep-in">
                            @foreach ($choices[$name] as $value => $text)
                                <option value="{{ $value }}" @selected((string) ($filters[$name] ?? '') === (string) $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <div class="ep-field fr-filter fr-filter--date">
                    <label for="filtre-date">{{ __('portail.freight.filters.date') }}</label>
                    <input id="filtre-date" name="date" class="ep-in" type="date" value="{{ $filters['date'] ?? '' }}">
                </div>
                <button type="submit" class="ep-pill ep-pill--dark fr-filter-btn">{{ __('portail.freight.filters.submit') }}<span class="ep-dot"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M11 18a7 7 0 1 0 0-14a7 7 0 0 0 0 14zM20 20l-4-4"></path></svg></span></button>
                @if ($filters)
                    <a href="{{ route('app.freight.index', ['onglet' => $tab]) }}" class="ep-go fr-reset">{{ __('portail.freight.filters.reset') }}</a>
                @endif
            </form>
        @endif

        <div class="fr-grid">
            <div class="fr-list">
                @if ($tab === 'offres')
                    <span class="fr-count"><span class="ep-label">{{ trans_choice('portail.freight.results', $list->total()) }}</span></span>
                    @forelse ($list as $offer)
                        @php($row = $screen->offerRow($user, $offer))
                        <x-portail.freight-row :row="$row">
                            <a href="{{ $row['url'] }}" class="ep-pill ep-pill--line ep-pill--sm">{{ $row['cta'] }}<span class="sr-only"> · {{ $offer->reference }}</span></a>
                        </x-portail.freight-row>
                    @empty
                        <section class="ep-card">
                            <x-portail.empty-state icon="fret" :title="__('portail.freight.empty.'.($filters ? 'offres_filtered' : 'offres'))" :text="__('portail.freight.empty.text')" />
                        </section>
                    @endforelse
                    <x-portail.pagination :paginator="$list" :label="__('portail.freight.pages.offers')" />
                @elseif ($tab === 'camions')
                    <span class="fr-count"><span class="ep-label">{{ trans_choice('portail.freight.results', $list->total()) }}</span></span>
                    @forelse ($list as $capacity)
                        @php($can = FreightAbilities::capacity($user, $capacity))
                        <x-portail.freight-row :row="$screen->capacityRow($user, $capacity)">
                            @if (FreightAbilities::isMember($user, $capacity->organization_id))
                                @if ($can['can_close'])
                                    @include('portail.app.freight.close-capacity')
                                @endif
                            @else
                                <details class="fr-pop">
                                    <summary class="ep-pill ep-pill--line ep-pill--sm">{{ __('portail.freight.cta.contact') }}<span class="sr-only"> · {{ $screen::route($capacity) }}</span></summary>
                                    <div class="fr-pop-body">
                                        <p class="ep-h4">{{ __('portail.freight.contacts.title') }}</p>
                                        @include('portail.app.freight.contacts', ['contacts' => FreightContacts::for($user, $capacity->organization)])
                                    </div>
                                </details>
                            @endif
                        </x-portail.freight-row>
                    @empty
                        <section class="ep-card">
                            <x-portail.empty-state icon="fret" :title="__('portail.freight.empty.'.($filters ? 'camions_filtered' : 'camions'))" :text="__('portail.freight.empty.text')" />
                        </section>
                    @endforelse
                    <x-portail.pagination :paginator="$list" :label="__('portail.freight.pages.capacities')" />
                @else
                    @if ($offers->total() + $proposals->total() + $capacities->total() === 0)
                        <section class="ep-card">
                            <x-portail.empty-state icon="fret" :title="__('portail.freight.mine.empty')" :text="__('portail.freight.mine.empty_text')" />
                        </section>
                    @endif

                    @if ($offers->total() > 0)
                        <section class="fr-section" aria-labelledby="mes-offres">
                            <span class="fr-count"><h2 class="ep-label" id="mes-offres">{{ __('portail.freight.mine.offers') }} ({{ $offers->total() }})</h2></span>
                            @foreach ($offers as $offer)
                                @php($row = $screen->offerRow($user, $offer, mine: true))
                                <x-portail.freight-row :row="$row">
                                    <a href="{{ $row['url'] }}" class="ep-pill ep-pill--line ep-pill--sm">{{ $row['cta'] }}<span class="sr-only"> · {{ $offer->reference }}</span></a>
                                </x-portail.freight-row>
                            @endforeach
                            <x-portail.pagination :paginator="$offers" :label="__('portail.freight.pages.offers')" />
                        </section>
                    @endif

                    @if ($proposals->total() > 0)
                        <section class="fr-section" aria-labelledby="mes-propositions">
                            <span class="fr-count"><h2 class="ep-label" id="mes-propositions">{{ __('portail.freight.mine.proposals') }} ({{ $proposals->total() }})</h2></span>
                            @foreach ($proposals as $proposal)
                                @continue($proposal->offer === null)
                                @php($row = $screen->proposalRow($proposal))
                                <x-portail.freight-row :row="$row">
                                    @unless ($proposal->offer->trashed())
                                        <a href="{{ $row['url'] }}" class="ep-pill ep-pill--line ep-pill--sm">{{ __('portail.freight.cta.view_offer') }}<span class="sr-only"> · {{ $proposal->offer->reference }}</span></a>
                                    @endunless
                                </x-portail.freight-row>
                            @endforeach
                            <x-portail.pagination :paginator="$proposals" :label="__('portail.freight.pages.proposals')" />
                        </section>
                    @endif

                    @if ($capacities->total() > 0)
                        <section class="fr-section" aria-labelledby="mes-camions">
                            <span class="fr-count"><h2 class="ep-label" id="mes-camions">{{ __('portail.freight.mine.capacities') }} ({{ $capacities->total() }})</h2></span>
                            @foreach ($capacities as $capacity)
                                <x-portail.freight-row :row="$screen->capacityRow($user, $capacity)">
                                    @if (FreightAbilities::capacity($user, $capacity)['can_close'])
                                        @include('portail.app.freight.close-capacity')
                                    @endif
                                </x-portail.freight-row>
                            @endforeach
                            <x-portail.pagination :paginator="$capacities" :label="__('portail.freight.pages.capacities')" />
                        </section>
                    @endif
                @endif
            </div>

            <aside class="ep-dark fr-dark" aria-labelledby="publier-titre">
                @include('portail.app.freight.publish-'.$aside)
            </aside>
        </div>
    </div>
@endsection
