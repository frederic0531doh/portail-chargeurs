{{-- PROVISOIRE : écran à intégrer d'après Main.dc.html (/portail-page Accueil). --}}
@extends('layouts.portail-public', ['active' => 'Accueil'])

@section('content')
    <section class="pagehead">
        <div class="ep-wrap" style="padding-top: 48px; padding-bottom: 72px; display: flex; flex-direction: column; gap: 22px">
            <span class="mx-eyebrow" style="color: #FFFFFF; display: inline-flex; align-items: center; gap: 10px"><span class="mx-pulse"></span>{{ __('portail.home.badge') }}</span>
            <h1 class="ep-h2" style="color: #FFFFFF; max-width: 720px">{{ __('portail.home.title') }} <span style="color: #F27E2F">{{ __('portail.home.accent') }}</span></h1>
            <p class="ep-lead" style="color: #D5DEEA; max-width: 58ch">{{ __('portail.home.lead') }}</p>
        </div>
    </section>

    <section class="ep-sec" id="services">
        <div class="ep-wrap">
            <x-portail.draft-notice style="margin-bottom: 40px" />
            <x-portail.section-head :eyebrow="__('portail.home.services_eyebrow')" :title="__('portail.home.services_title')" :accent="__('portail.home.services_accent')" :lead="__('portail.home.services_lead')" />
            <div class="ep-grid ep-g4">
                @foreach ($services as $service)
                    <x-portail.service-card :service="$service" />
                @endforeach
            </div>
        </div>
    </section>

    <section class="ep-wrap" id="aide" style="padding-bottom: 96px">
        <div class="ep-split" style="gap: 20px">
            <div class="main" style="display: flex; flex-direction: column; gap: 10px">
                <span class="mx-eyebrow">{{ __('portail.home.notices_eyebrow') }}</span>
                <h2 class="ep-h2" style="font-size: 38px; line-height: 44px; margin-bottom: 12px">{{ __('portail.home.notices_title') }}</h2>
                @foreach ($notices as $notice)
                    <div class="ep-row" style="justify-content: space-between" lang="fr">
                        <span style="display: flex; gap: 14px; align-items: center"><x-portail.status-badge :label="$notice['label']" :color="$notice['color']" /><span class="ep-sm" style="color: #1F2A37">{{ $notice['text'] }}</span></span>
                        <span class="ep-xs" style="white-space: nowrap">{{ $notice['date'] }}</span>
                    </div>
                @endforeach
            </div>
            <div class="side ep-dark">
                <span class="ep-num-label">{{ __('portail.help.eyebrow') }}</span>
                <h3 class="ep-h3" style="font-size: 26px; line-height: 32px">{{ __('portail.help.title') }}</h3>
                <p class="ep-sm">{{ __('portail.help.text') }}</p>
                <p class="ep-sm" style="color: #FFFFFF">+225 27 21 25 99 33<br>info@oic.ci</p>
                <x-portail.pill :href="route('help')" icon="arrow" style="align-self: flex-start">{{ __('portail.actions.ticket') }}</x-portail.pill>
            </div>
        </div>
    </section>
@endsection
