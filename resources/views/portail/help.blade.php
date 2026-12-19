{{--
    Aide (aucune maquette) : bandeau et cartes de la fiche service. Styles : pages/service.css et pages/aide.css.
    TODO portail-api : formulaire de ticket sans compte, à ajouter ici avec le module Assistance.
--}}
@extends('layouts.portail-public', ['active' => 'Aide', 'title' => __('portail.nav.help'), 'description' => __('portail.help.description')])

@php
    $address = array_filter([$contact['address'] ?? null, $contact['postal_box'] ?? null], \App\Http\Controllers\Portail\Support\Catalog::isProvided(...));
    $byCategory = $published->groupBy(fn ($service) => $service->category->value);
@endphp

@section('content')
    <section class="pagehead">
        <svg aria-hidden="true" viewBox="0 0 1440 460" preserveAspectRatio="none" class="sv-routes">
            <path class="mx-route" d="M-40 400 C 320 330, 560 440, 860 330 S 1260 180, 1500 220" fill="none" stroke="#F27E2F" stroke-width="2"></path>
            <path class="mx-route slow" d="M-40 440 C 420 400, 700 460, 1000 400 S 1320 330, 1500 360" fill="none" stroke="#BDC8DC" stroke-width="1.2"></path>
        </svg>
        <div class="ep-wrap sv-head">
            <div class="sv-intro">
                <nav aria-label="{{ __('portail.service.breadcrumb') }}" class="sv-crumbs">
                    <a href="{{ route('home') }}">{{ __('portail.nav.home') }}</a>
                    <span aria-current="page">{{ __('portail.nav.help') }}</span>
                </nav>
                <span class="mx-eyebrow">{{ __('portail.help.eyebrow') }}</span>
                <h1 class="sv-h1">{{ __('portail.help.title') }}</h1>
                <span aria-hidden="true" class="sv-rule"></span>
                <p class="sv-lead">{{ __('portail.help.lead') }}</p>
            </div>
            <div class="mx-glass hp-contact" id="contact">
                <h2 class="ep-h3">{{ __('portail.help.contact') }}</h2>
                <dl>
                    @foreach (['phone', 'email'] as $type)
                        <div><dt>{{ __('portail.help.'.$type) }}</dt><dd class="hp-strong"><x-portail.contact-link :type="$type" :value="$contact[$type] ?? null" /></dd></div>
                    @endforeach
                    <div><dt>{{ __('portail.help.address') }}</dt><dd lang="fr">@forelse ($address as $line){{ $line }}@unless ($loop->last)<br>@endunless @empty[à fournir]@endforelse</dd></div>
                    {{-- TODO portail-api : horaires d'ouverture, absents de settings.contact. --}}
                    <div><dt>{{ __('portail.help.hours') }}</dt><dd lang="fr">[à fournir]</dd></div>
                </dl>
            </div>
        </div>
    </section>

    <section class="ep-sec" id="questions">
        <div class="ep-wrap">
            <x-portail.section-head :eyebrow="__('portail.help.faq_eyebrow')" :title="__('portail.help.faq_title')" :accent="__('portail.help.faq_accent')" />
            <div class="ep-split sv-split">
                <div class="main hp-faqs">
                    @forelse ($groups as $group)
                        @php $service = $group['service']; @endphp
                        <div class="hp-group">
                            <div class="hp-group-head">
                                @if ($service)
                                    <x-portail.translated :model="$service" field="title" tag="h3" class="ep-h3" />
                                    <a href="{{ route('services.show', $service) }}" class="ep-go">{{ __('portail.actions.see_sheet') }}<span class="sr-only"> {{ $service->code }}</span> <x-portail.icon name="arrow" size="16" stroke="2" /></a>
                                @else
                                    <h3 class="ep-h3">{{ __('portail.help.faq_general') }}</h3>
                                @endif
                            </div>
                            <x-portail.accordion :items="$group['faqs']" :id="'faq-'.($service->slug ?? 'general')" :open="$loop->first ? 0 : -1" />
                        </div>
                    @empty
                        <div class="ep-card"><x-portail.empty-state icon="search" :title="__('portail.help.faq_empty')" :text="__('portail.help.faq_empty_text')" /></div>
                    @endforelse
                </div>

                <aside class="side">
                    <div class="ep-dark">
                        <h2 class="ep-h3">{{ __('portail.help.account') }}</h2>
                        @if ($spaceUrl)
                            <p class="ep-sm">{{ __('portail.help.account_member') }}</p>
                            <x-portail.pill :href="$spaceUrl" icon="arrow" class="sv-action">{{ __('portail.actions.my_space') }}</x-portail.pill>
                        @else
                            <p class="ep-sm">{{ $registrationOpen ? __('portail.auth.register_text') : __('domain.registration_closed') }}</p>
                            <x-portail.pill :href="route('login')" icon="login" class="sv-action">{{ __('portail.actions.login') }}</x-portail.pill>
                            @if ($registrationOpen)
                                <x-portail.pill :href="route('register')" variant="ghost" class="sv-action">{{ __('portail.actions.register_shipper') }}</x-portail.pill>
                            @endif
                            <a href="{{ route('password.request') }}" class="hp-forgot">{{ __('portail.auth.forgot') }}</a>
                        @endif
                    </div>
                </aside>
            </div>
        </div>
    </section>

    <section class="ep-wrap hp-services" id="fiches">
        <x-portail.section-head :eyebrow="__('portail.help.services_eyebrow')" :title="__('portail.help.services_title')" :accent="__('portail.help.services_accent')" />
        @if ($published->isEmpty())
            <div class="ep-card"><x-portail.empty-state icon="box" :title="__('portail.home.catalog_empty')" :text="__('portail.home.catalog_empty_text')" /></div>
        @else
            <div class="ep-grid ep-g3">
                @foreach (array_filter(['online', 'field', 'support'], $byCategory->has(...)) as $category)
                    <div class="hp-category">
                        <h3 class="mx-eyebrow">{{ __('portail.footer.'.$category) }}</h3>
                        <ul>
                            @foreach ($byCategory[$category] as $service)
                                <li><a href="{{ route('services.show', $service) }}" class="ep-row"><span class="pt-ic"><x-portail.icon :name="$service->icon ?? ''" /></span><x-portail.translated :model="$service" field="title" class="ep-label" /></a></li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
@endsection
