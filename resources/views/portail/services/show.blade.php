{{-- Fiche service (Invite-Service.dc.html). Styles : resources/css/portail/pages/service.css. --}}
@php
    // Textes propres au service (lang/*/portail.php, `service.custom.<slug>`) ; à défaut, texte commun.
    $own = fn (string $key) => \Illuminate\Support\Facades\Lang::has($path = "portail.service.custom.{$service->slug}.{$key}") ? __($path) : null;
    $text = fn (string $key) => $own($key) ?? __("portail.service.default.{$key}");
    // Contenu sans traduction : affiché en français, avec lang="fr".
    $french = fn ($model, string $field) => ! app()->isLocale('fr') && blank($model->{$field.'_en'});
    // Nom court : « BSC en ligne » pour « BSC en ligne — Bordereau de Suivi de Cargaison ».
    $short = fn ($model) => \Illuminate\Support\Str::before($model->t('title'), ' — ');
    $category = $service->category->value;
@endphp
@extends('layouts.portail-public', ['active' => 'Services', 'title' => $service->t('title'), 'description' => $service->t('summary')])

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
                    <a href="{{ route('home') }}/#services">{{ __('portail.nav.services') }}</a>
                    <span aria-current="page" @if ($french($service, 'title')) lang="fr" @endif>{{ $short($service) }}</span>
                </nav>
                <span class="mx-eyebrow">{{ __('portail.service.categories.'.$category) }} · {{ $service->code }}</span>
                <x-portail.translated :model="$service" field="title" tag="h1" class="sv-h1" />
                <span aria-hidden="true" class="sv-rule"></span>
                <x-portail.translated :model="$service" field="summary" tag="p" class="sv-lead" />
                <div class="ep-chips">
                    @foreach ($own('facts') ?? [] as $fact)
                        <span class="mx-glass sv-fact">{{ $fact }}</span>
                    @endforeach
                    {{-- Tarifs et délais : une seule colonne, en français, dans le domaine. --}}
                    <span class="mx-glass sv-fact">{{ __('portail.service.delay') }} <span lang="fr">{{ $service->delay_note ?: '[à fournir]' }}</span></span>
                    <span class="mx-glass sv-fact">{{ __('portail.service.cost') }} <span lang="fr">{{ $service->fee_note ?: '[à fournir]' }}</span></span>
                </div>
            </div>
            <div class="sv-cover">
                <img src="{{ $cover['url'] }}" alt="{{ $cover['alt'] }}">
                @if ($category === 'online')
                    <span class="sv-live"><span class="mx-pulse"></span>{{ __('portail.service.online_badge') }}</span>
                @endif
            </div>
        </div>
    </section>

    <section class="ep-sec">
        <div class="ep-wrap ep-split sv-split">
            <div class="main sv-main">
                @if ($provided['about'])
                    <div class="sv-block">
                        <h2 class="ep-h2">{{ $text('about') }}</h2>
                        <x-portail.translated :model="$service" field="body" tag="p" class="ep-txt sv-text" />
                        @if ($own('points'))
                            <ul class="ep-list">
                                @foreach ($own('points') as $point)
                                    <li>{{ $point }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif

                @if ($provided['audience'])
                    <div class="sv-block" id="public">
                        <h2 class="ep-h2">{{ __('portail.service.audience') }}</h2>
                        @if (is_array($audience))
                            <div class="ep-chips" @if ($french($service, 'audience')) lang="fr" @endif>@foreach ($audience as $item)<span class="ep-chip">{{ $item }}</span>@endforeach</div>
                        @else
                            <x-portail.translated :model="$service" field="audience" tag="p" class="ep-txt sv-text" />
                        @endif
                    </div>
                @endif

                @if ($provided['steps'])
                    <div class="sv-block" id="etapes">
                        <h2 class="ep-h2">{{ $text('steps') }}</h2>
                        <ol class="sv-steps">
                            @foreach ($service->steps as $step)
                                <li class="ep-row">
                                    <span class="ep-ico" aria-hidden="true">{{ sprintf('%02d', $loop->iteration) }}</span>
                                    <span class="sv-step">
                                        <x-portail.translated :model="$step" field="title" class="ep-h4" />
                                        @if (filled($step->t('text')))<x-portail.translated :model="$step" field="text" class="ep-sm" />@endif
                                    </span>
                                    <x-portail.status-badge :color="$step->requires_account ? 'draft' : 'info'" :label="__($step->requires_account ? 'portail.service.step_account' : 'portail.service.step_free')" />
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @endif

                @if ($provided['requirements'])
                    <div class="sv-block" id="pieces">
                        <h2 class="ep-h2">{{ __('portail.service.requirements') }}</h2>
                        <div class="ep-panel sv-panel">
                            <ul class="ep-list">
                                @foreach ($service->requirements as $requirement)
                                    <x-portail.translated :model="$requirement" field="label" tag="li" />
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif

                {{-- Rubriques attendues de l'OIC : une seule mention, plutôt que des titres vides. --}}
                @if ($missing)
                    <div class="ep-panel sv-panel" id="a-venir">
                        <h2 class="ep-h4">{{ __('portail.service.missing') }}</h2>
                        <p class="ep-sm">{{ \Illuminate\Support\Str::ucfirst(collect($missing)->map(fn ($key) => __('portail.service.missing_items.'.$key))->join(', ')) }}{{ app()->isLocale('fr') ? ' :' : ':' }} <span lang="fr">[à fournir]</span></p>
                        <p class="ep-sm">{{ __('portail.service.missing_text') }}</p>
                    </div>
                @endif

                @if ($faqs->isNotEmpty())
                    <div class="sv-block" id="questions">
                        <h2 class="ep-h2">{{ __('portail.service.faq') }}</h2>
                        <x-portail.accordion :items="$faqs" />
                    </div>
                @endif
            </div>

            <aside class="side sv-side">
                <div class="sv-stick">
                    <div class="ep-dark">
                        <span class="sv-lock"><x-portail.icon :name="$service->requires_account ? 'lock' : 'eye'" size="16" stroke="2" />{{ __($service->requires_account ? 'portail.service.account_required' : 'portail.service.free_access') }}</span>
                        @if ($service->requires_account || blank($service->t('access_note')))
                            <h2 class="ep-h3">{{ $text('action') }}</h2>
                        @else
                            <x-portail.translated :model="$service" field="access_note" tag="h2" class="ep-h3" />
                        @endif
                        @if ($visitor === 'guest')
                            <p class="ep-sm">{{ $service->requires_account ? $text('action_text') : __('portail.service.free_text') }}</p>
                            <x-portail.pill :href="$actionUrl" icon="arrow" class="sv-action">{{ $text('login') }}</x-portail.pill>
                            <x-portail.pill :href="route('register')" variant="ghost" class="sv-action">{{ __('portail.actions.register_shipper') }}</x-portail.pill>
                        @else
                            <p class="ep-sm">{{ __("portail.service.{$visitor}_text") }}</p>
                            <x-portail.pill :href="$actionUrl" icon="arrow" class="sv-action">{{ __($visitor === 'staff' ? 'portail.service.open_admin' : 'portail.service.open_space') }}</x-portail.pill>
                        @endif
                    </div>

                    {{-- Seuls les documents publiés dont le fichier existe sont proposés. --}}
                    @if ($service->documents->isNotEmpty())
                        <div class="ep-card sv-card">
                            <h2 class="ep-label">{{ __('portail.service.documents') }}</h2>
                            @forelse ($documents as $document)
                                <a href="{{ route('services.document', [$service, $document]) }}" class="ep-row sv-doc"><x-portail.translated :model="$document" field="title" class="ep-sm" /><span class="ep-chip ep-chip--tint">{{ \Illuminate\Support\Str::upper(pathinfo($document->path, PATHINFO_EXTENSION)) ?: $document->kind->label() }}</span></a>
                            @empty
                                <p class="ep-sm">{{ __('portail.service.documents_none') }} <span lang="fr">[à fournir]</span></p>
                            @endforelse
                        </div>
                    @endif

                    <div class="ep-panel sv-card">
                        <h2 class="ep-label">{{ __('portail.service.question') }}</h2>
                        <p class="ep-sm"><x-portail.contact-link type="phone" :value="$contact['phone'] ?? null" /> · <x-portail.contact-link type="email" :value="$contact['email'] ?? null" /></p>
                        {{-- TODO portail-api : « Créer un ticket » dans la maquette, à remettre avec l'action de ticket invité. --}}
                        <a href="{{ route('home') }}/#aide" class="ep-go">{{ __('portail.actions.contact') }} <x-portail.icon name="arrow" size="16" stroke="2" /></a>
                    </div>
                </div>
            </aside>
        </div>
    </section>

    @if ($others->isNotEmpty())
        <section class="ep-wrap sv-others">
            <div class="ep-head"><div><h2 class="ep-h2">{{ __('portail.service.others.'.$category) }}</h2></div></div>
            <div class="ep-grid">
                @foreach ($others as $other)
                    <a href="{{ route('services.show', $other) }}" class="ep-card">
                        <span class="sv-other-top"><span class="pt-ic"><x-portail.icon :name="$other->icon" /></span><span class="pt-sig">{{ $other->code }}</span></span>
                        <span class="ep-h4" @if ($french($other, 'title')) lang="fr" @endif>{{ $short($other) }}</span>
                        <span class="ep-go">{{ __('portail.actions.see_sheet') }} <x-portail.icon name="arrow" size="16" stroke="2" /></span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
@endsection
