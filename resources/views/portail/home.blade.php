{{-- Accueil du portail (Main.dc.html). Styles propres à la page : resources/css/portail/pages/accueil.css. --}}
@extends('layouts.portail-public', ['active' => 'Accueil'])

@push('styles')
    {{-- Sans JavaScript, les filtres ne peuvent rien filtrer : ils sont masqués et tous les services restent affichés. --}}
    <noscript><style>.hm-tabs{display:none}</style></noscript>
@endpush

@section('content')
    {{-- Bandeau --}}
    <section class="hm-hero">
        <img src="{{ asset('images/portail/port-abidjan-conteneurs.jpg') }}" alt="" class="hm-hero-img" width="1376" height="768" fetchpriority="high">
        <div aria-hidden="true" class="hm-hero-veil"></div>
        <svg aria-hidden="true" viewBox="0 0 1440 640" preserveAspectRatio="xMidYMid slice" class="hm-routes">
            <path class="mx-route" d="M-40 540 C 300 470, 520 600, 820 470 S 1260 300, 1500 340" fill="none" stroke="#F27E2F" stroke-width="2"></path>
            <path class="mx-route slow" d="M-40 610 C 380 560, 640 640, 980 540 S 1300 470, 1500 500" fill="none" stroke="#BDC8DC" stroke-width="1.5"></path>
            <path class="mx-route" d="M640 700 C 740 520, 940 400, 1200 240 S 1400 100, 1520 40" fill="none" stroke="#46A24B" stroke-width="1.5"></path>
        </svg>
        <div class="ep-wrap hm-hero-in">
            <div class="hm-intro">
                <span class="hm-badge"><span class="mx-pulse"></span><span class="mx-eyebrow">{{ __('portail.home.badge') }}</span></span>
                <h1 class="hm-h1">{{ __('portail.home.title') }} <span>{{ __('portail.home.accent') }}</span></h1>
                <p class="hm-lead">{{ __('portail.home.lead') }}</p>
                <form role="search" method="get" action="{{ route('home') }}/#services" class="mx-glass hm-search">
                    <label for="q" class="sr-only">{{ __('portail.home.search_label') }}</label>
                    <span class="hm-search-in">
                        <x-portail.icon name="search" size="20" stroke="2" />
                        <input id="q" name="q" type="search" value="{{ $search }}" maxlength="100" placeholder="{{ __('portail.home.search_placeholder') }}">
                    </span>
                    <x-portail.pill type="submit" icon="arrow" style="min-height: 50px">{{ __('portail.home.search_submit') }}</x-portail.pill>
                </form>
                @if ($quickLinks)
                    <div class="ep-chips">
                        @foreach ($quickLinks as $slug)
                            <a href="{{ route('services.show', $slug) }}" class="hq">{{ __('portail.home.quick.'.$slug) }}</a>
                        @endforeach
                    </div>
                @endif
            </div>
            <aside class="mx-glass hm-aside" aria-label="{{ __($spaceUrl ? 'portail.actions.my_space' : 'portail.home.guest_mode') }}">
                <span class="hm-aside-top"><span class="mx-eyebrow">{{ __($spaceUrl ? 'portail.actions.my_space' : 'portail.home.guest_mode') }}</span><span class="hm-live"><span class="mx-pulse"></span>{{ __('portail.home.platforms') }}</span></span>
                @if ($spaceUrl)
                    <p class="hm-aside-title">{{ __('portail.app.hello', ['name' => auth()->user()->name]) }}</p>
                    <p class="hm-aside-text">{{ __('portail.home.member_text') }}</p>
                    <x-portail.pill :href="$spaceUrl" icon="arrow" style="justify-content: center">{{ __('portail.actions.my_space') }}</x-portail.pill>
                @else
                    <p class="hm-aside-title">{{ __('portail.home.guest_title') }}</p>
                    <p class="hm-aside-text">{{ __('portail.home.guest_text') }}</p>
                    <x-portail.pill :href="route('login')" icon="arrow" style="justify-content: center">{{ __('portail.actions.login') }}</x-portail.pill>
                    <x-portail.pill :href="route('register')" variant="ghost" style="justify-content: center">{{ __('portail.actions.register_shipper') }}</x-portail.pill>
                @endif
            </aside>
        </div>
    </section>

    {{-- Bandeau défilant : en pause au survol et au focus. Seule la première copie de la liste est lue. --}}
    @if ($catalog->isNotEmpty())
        @php
            $copies = 2 * (int) ceil(12 / $catalog->count()); // assez de noms pour remplir l'écran, puis la boucle
        @endphp
        <div class="tk-wrap" role="group" aria-label="{{ __('portail.home.ticker') }}" tabindex="0">
            <div class="tk">
                @for ($copy = 0; $copy < $copies; $copy++)
                    <div class="tk-set" @if ($copy) aria-hidden="true" @endif>
                        @foreach ($catalog as $service)
                            <span class="tk-item">@isset($shortNames[$service->slug]){{ __('portail.services.'.$shortNames[$service->slug]) }}@else<x-portail.translated :model="$service" field="title" />@endisset<i aria-hidden="true"></i></span>
                        @endforeach
                    </div>
                @endfor
            </div>
        </div>
    @endif

    {{-- 01 — Services --}}
    <section class="ep-sec" id="services" x-data="portailTabs('all')">
        <div class="ep-wrap">
            <x-portail.section-head class="rv" :eyebrow="__('portail.home.services_eyebrow')" :title="__('portail.home.services_title')" :accent="__('portail.home.services_accent')" :lead="__('portail.home.services_lead')">
                @if ($services->isNotEmpty())
                    <x-portail.tabs class="hm-tabs" :tabs="$tabs" active="all" id="categorie" panel="services-liste" :label="__('portail.home.categories.label')" />
                @endif
            </x-portail.section-head>

            @if ($search !== '')
                <p class="ep-txt hm-results" role="status">
                    {{ trans_choice('portail.home.search_results', $services->count(), ['query' => $search]) }}
                    <a href="{{ route('home') }}/#services">{{ __('portail.actions.clear_search') }}</a>
                </p>
            @endif

            @if ($services->isNotEmpty())
                <div id="services-liste" role="tabpanel" aria-labelledby="categorie-all" :aria-labelledby="'categorie-' + tab" @class(['ep-grid ep-g4', 'hm-found' => $search !== ''])>
                    @foreach ($services as $service)
                        <x-portail.service-card :service="$service" class="rv" data-category="{{ $service->category->value }}" x-show="tab === 'all' || tab === $el.dataset.category" />
                    @endforeach
                </div>
            @elseif ($search === '')
                <x-portail.empty-state class="ep-band" :title="__('portail.home.catalog_empty')" :text="__('portail.home.catalog_empty_text')" />
            @endif
        </div>
    </section>

    {{-- 02 — Invité ou inscrit. [à fournir] : motif transports, en fond à 5 % d'opacité dans la maquette. --}}
    <section class="hm-ways">
        <div class="ep-wrap">
            <x-portail.section-head dark class="rv" :eyebrow="__('portail.home.ways_eyebrow')" :title="__('portail.home.ways_title')" />
            <div class="ep-grid ep-g2">
                <div class="mx-glass hm-way rv">
                    <span class="mx-eyebrow">{{ __('portail.home.without_account') }}</span>
                    <h3 class="ep-h3">{{ __('portail.home.without_account_title') }}</h3>
                    <ul class="ep-list">
                        @foreach (__('portail.home.without_account_items') as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                        <li><a href="{{ route('help') }}">{{ __('portail.actions.contact') }}</a></li>
                    </ul>
                </div>
                <div class="hm-way hm-way--light rv">
                    <span class="mx-eyebrow">{{ __('portail.home.with_account') }}</span>
                    <h3 class="ep-h3">{{ __('portail.home.with_account_title') }}</h3>
                    <ul class="ep-list">
                        @foreach (__('portail.home.with_account_items') as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                    <div class="hm-way-actions">
                        @if ($spaceUrl)
                            <x-portail.pill :href="$spaceUrl" icon="arrow">{{ __('portail.actions.my_space') }}</x-portail.pill>
                        @else
                            <x-portail.pill :href="route('register')" icon="arrow">{{ __('portail.auth.submit_register') }}</x-portail.pill>
                            <x-portail.pill :href="route('app.dashboard')" variant="line">{{ __('portail.home.see_space') }}</x-portail.pill>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- 03 — Inscription --}}
    <section class="ep-sec">
        <div class="ep-wrap">
            <x-portail.section-head class="rv" :eyebrow="__('portail.home.steps_eyebrow')" :title="__('portail.home.steps_title')" :accent="__('portail.home.steps_accent')" />
            <div class="ep-grid ep-g3">
                @foreach (__('portail.home.steps') as $step)
                    <div class="ep-card hov rv"><span class="ep-big hm-num">{{ sprintf('%02d', $loop->iteration) }}</span><h3 class="ep-h4">{{ $step['title'] }}</h3><p class="ep-sm">{{ $step['text'] }}</p></div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- 04 — Avis et assistance --}}
    <section class="ep-wrap hm-news" id="aide">
        <div class="ep-split" style="gap: 20px">
            <div class="main hm-notices">
                <span class="mx-eyebrow">{{ __('portail.home.notices_eyebrow') }}</span>
                <h2 class="ep-h2 hm-h2">{{ __('portail.home.notices_title') }}</h2>
                @forelse ($notices as $notice)
                    {{-- Un avis avec un texte se déplie sur place. --}}
                    @php
                        $hasBody = filled($notice->t('body'));
                        $date = $notice->starts_at ?? $notice->created_at;
                    @endphp
                    <{{ $hasBody ? 'details' : 'div' }} class="hm-notice rv">
                        <{{ $hasBody ? 'summary' : 'div' }} class="ep-row">
                            <span class="hm-notice-text"><x-portail.status-badge :status="$notice->kind" /><x-portail.translated :model="$notice" field="title" class="ep-sm" style="color: #1F2A37" /></span>
                            <time class="ep-xs" datetime="{{ $date?->toIso8601String() }}">{{ \App\Support\DisplayDate::format($date) }}</time>
                        </{{ $hasBody ? 'summary' : 'div' }}>
                        @if ($hasBody)<x-portail.translated :model="$notice" field="body" tag="p" class="ep-sm hm-notice-body" />@endif
                    </{{ $hasBody ? 'details' : 'div' }}>
                @empty
                    <p class="ep-row ep-sm">{{ __('portail.home.notices_empty') }}</p>
                @endforelse
            </div>
            <div class="side ep-dark rv">
                <span class="ep-num-label">{{ __('portail.help.eyebrow') }}</span>
                <h3 class="ep-h3" style="font-size: 26px; line-height: 32px">{{ __('portail.help.title') }}</h3>
                <p class="ep-sm">{{ __('portail.help.text') }}</p>
                <p class="ep-sm hm-contact"><x-portail.contact-link type="phone" :value="$contact['phone'] ?? null" /><br><x-portail.contact-link type="email" :value="$contact['email'] ?? null" /></p>
                {{-- TODO portail-api : bouton « Créer un ticket » de la maquette, à remettre avec l'action de ticket invité. --}}
                <p class="ep-sm">{{ __('portail.help.form_soon') }}</p>
                <x-portail.pill :href="route('help')" icon="arrow" class="hm-help">{{ __('portail.help.open') }}</x-portail.pill>
            </div>
        </div>
    </section>
@endsection
